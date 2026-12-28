<?php

namespace Tests\Feature;

use App\Enums\DayStatus;
use App\Models\AnomalyDetection;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\AttendanceVerification;
use App\Models\EmployeeShift;
use App\Models\HolidayCalendar;
use App\Models\LivenessChallenge;
use App\Models\PermissionRequest;
use App\Models\ShiftTemplate;
use App\Models\WorkSchedule;
use App\Services\Ai\BiometricVault;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Attendance\ScheduleResolver;
use App\Services\SettingStore;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    public function test_full_day_through_live_verification(): void
    {
        $area = $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $r = $this->punch($e)->assertOk()->assertJson(['status' => 'accepted']);
        $event = AttendanceEvent::firstWhere('receipt_no', $r['receipt_no']);
        $this->assertSame(['2026-03-03 08:00:00', $area->id, 'inside', 'live_ai'], [$event->occurred_at->toDateTimeString(), $event->geofence_polygon_id, $event->geofence_result, $event->method]);
        $this->travelTo('2026-03-03 16:35:00');
        $this->punch($e, 'check_out')->assertOk();
        $rec = AttendanceRecord::first();
        $this->assertSame([DayStatus::OnTime, 'tepat_waktu', 'tepat_waktu', 0, 455], [$rec->status, $rec->in_status, $rec->out_status, $rec->late_minutes, $rec->work_minutes]);
        $this->get("/attendance/receipt/{$event->id}")->assertOk()->assertSee($event->receipt_no);
        $this->assertSame('0.8200', AttendanceVerification::first()->face_similarity);
    }

    public function test_supervisor_checks_in_and_out_at_different_registered_places(): void
    {
        $this->area();
        $far = ['type' => 'Polygon', 'coordinates' => [array_map(fn ($c) => [$c[0] + 0.1, $c[1]], self::RING)]]; // sekitar 11 km ke timur
        $branch = $this->area(['name' => 'Cabang', 'access_mode' => 'restricted'], $far);
        $there = ['longitude' => 98.771] + self::INSIDE;
        $this->fakeAi();
        $spv = $this->enrolled('pegawai', ['position_id' => $this->position('Supervisor')]);
        $staff = $this->enrolled('pegawai', ['position_id' => $this->position('Staf')]);
        $this->punch($spv, 'check_in', $there)->assertUnprocessable()->assertJson(['code' => 'outside']); // belum didaftarkan
        $branch->update(['is_multi_site' => true]);
        $this->punch($spv, 'check_in', $there)->assertOk()->assertJson(['status' => 'accepted']);
        $this->punch($staff, 'check_in', $there)->assertUnprocessable()->assertJson(['code' => 'outside']);
        $this->travelTo('2026-03-03 16:35:00');
        $this->punch($spv, 'check_out')->assertOk()->assertJson(['status' => 'accepted']);
        $rec = AttendanceRecord::sole();
        $this->assertSame([DayStatus::OnTime, 455], [$rec->status, $rec->work_minutes]);
        $this->assertDatabaseMissing('anomaly_detections', ['employee_id' => $spv->id, 'type' => 'location_inconsistent']);
    }

    public function test_duplicate_is_rejected(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $this->punch($e)->assertOk();
        $this->travel(5)->minutes();
        $this->punch($e)->assertUnprocessable()->assertJson(['code' => 'duplicate']);
        $this->assertDatabaseCount('attendance_events', 1);
    }

    public function test_outside_polygon_is_rejected_with_message_and_trace(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $this->punch($e, 'check_in', self::OUTSIDE)->assertUnprocessable()->assertJson(['code' => 'outside', 'message' => 'Absensi ditolak. Anda berada di luar area absensi yang ditentukan.']);
        $this->assertDatabaseHas('attendance_events', ['employee_id' => $e->id, 'status' => 'rejected', 'attendance_record_id' => null]);
        $this->assertDatabaseCount('attendance_records', 0);
        $this->punch($e)->assertOk(); // boleh mencoba lagi setelah masuk area
    }

    public function test_low_gps_accuracy_goes_to_manual_review(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $this->punch($e, 'check_in', ['accuracy' => 350] + self::INSIDE)->assertOk()->assertJson(['status' => 'pending']);
        $this->assertSame(DayStatus::Pending, AttendanceRecord::first()->status);
        $event = AttendanceEvent::first();
        $this->actingAs($this->user('admin-kepegawaian'))->post("/monitor/events/{$event->id}", ['decision' => 'accept'])->assertSessionHas('success');
        $this->assertSame(DayStatus::OnTime, AttendanceRecord::first()->status);
        $this->assertNotNull($event->fresh()->reviewed_by);
    }

    public function test_face_mismatch_and_liveness_failures_are_rejected_and_flagged(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi(['result' => 'face_mismatch', 'passed' => false, 'similarity' => 0.12]);
        $this->punch($e)->assertUnprocessable()->assertJson(['code' => 'face_mismatch']);
        $this->fakeAi(['result' => 'liveness_failed', 'passed' => false, 'liveness_score' => 0.2]);
        $this->punch($e)->assertUnprocessable()->assertJson(['code' => 'liveness_failed']);
        foreach (['face_not_detected', 'multiple_faces', 'poor_lighting', 'low_quality', 'verification_timeout'] as $code) {
            LivenessChallenge::query()->delete();
            $this->fakeAi(['result' => $code, 'passed' => false]);
            $this->punch($e)->assertUnprocessable()->assertJson(['code' => $code]);
        }
        $this->assertDatabaseCount('attendance_events', 0);
        $this->assertEqualsCanonicalizing(['face_mismatch', 'liveness_failed'], AnomalyDetection::whereIn('type', ['face_mismatch', 'liveness_failed'])->pluck('type')->all());
        $this->assertTrue($e->user->fresh()->is_active, 'Kegagalan AI tidak boleh berakibat sanksi otomatis');
    }

    public function test_laravel_applies_its_own_thresholds_and_rejects_forged_answers(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi(['similarity' => 0.30]); // AI menyatakan lolos, skor di bawah ambang Laravel
        $this->punch($e)->assertJson(['code' => 'face_mismatch']);
        $this->fakeAi(['liveness_score' => 0.40]);
        $this->punch($e)->assertJson(['code' => 'liveness_failed']);
        $this->fakeAi(['session_id' => 'sesi-orang-lain']);
        $this->punch($e)->assertStatus(503);
        $this->fakeAi([], sign: false);
        $this->punch($e)->assertStatus(503)->assertJson(['code' => 'bad_signature']);
        $this->assertDatabaseCount('attendance_events', 0);
    }

    public function test_client_cannot_send_its_own_result_replay_or_hijack(): void
    {
        $this->area();
        [$e, $other] = [$this->enrolled(), $this->enrolled()];
        $this->fakeAi(['result' => 'face_mismatch', 'passed' => false]);
        $this->actingAs($e->user);
        $s = $this->postJson('/verification', ['purpose' => 'check_in'])->assertCreated();
        $body = ['nonce' => $s['nonce'], 'passed' => true, 'result' => 'passed', 'face_verified' => true] + self::INSIDE;
        $frames = ['nonce' => $s['nonce'], 'batch' => 1, 'frames' => [['t' => 1, 'data' => 'QUJD']]];
        $this->postJson("/verification/{$s['id']}/complete", $body)->assertStatus(409); // belum ada frame
        $this->actingAs($other->user)->postJson("/verification/{$s['id']}/frames", $frames)->assertNotFound();
        $this->actingAs($e->user)->postJson("/verification/{$s['id']}/frames", ['nonce' => str_repeat('x', 48)] + $frames)->assertNotFound();
        $this->postJson("/verification/{$s['id']}/frames", $frames)->assertOk();
        $this->postJson("/verification/{$s['id']}/frames", $frames)->assertStatus(409)->assertJson(['code' => 'replay']);
        $this->postJson("/verification/{$s['id']}/complete", $body)->assertJson(['code' => 'face_mismatch']);
        $this->postJson("/verification/{$s['id']}/complete", $body)->assertStatus(409);
        $this->assertDatabaseCount('attendance_events', 0);
    }

    public function test_challenge_expires_is_random_and_attempts_are_limited(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $this->actingAs($e->user);
        $s = $this->postJson('/verification', ['purpose' => 'check_in']);
        $this->travel(61)->seconds();
        $this->postJson("/verification/{$s['id']}/frames", ['nonce' => $s['nonce'], 'batch' => 1, 'frames' => [['t' => 1, 'data' => 'QUJD']]])->assertStatus(410)->assertJson(['code' => 'verification_timeout']);
        for ($i = 0; $i < 4; $i++) {
            $this->postJson('/verification', ['purpose' => 'check_in'])->assertCreated();
        }
        $this->postJson('/verification', ['purpose' => 'check_in'])->assertStatus(429)->assertJson(['code' => 'too_many_attempts']);
        foreach (LivenessChallenge::pluck('sequence') as $seq) {
            $this->assertSame('center', end($seq));
            $this->assertNotEmpty(array_intersect($seq, ['turn_left', 'turn_right']));
        }
    }

    public function test_ai_outage_is_reported_and_manual_path_works(): void
    {
        $this->area();
        $e = $this->enrolled();
        Http::swap(new Factory);
        Http::fake(fn () => throw new ConnectionException('mati'));
        $this->actingAs($e->user)->postJson('/verification', ['purpose' => 'check_in'])->assertStatus(503)->assertJson(['outage' => true]);
        $this->assertDatabaseCount('liveness_challenges', 0);
        $this->get('/attendance/live')->assertOk()->assertSee('AI service tidak dapat dihubungi');
        $this->post('/attendance/manual', ['type' => 'check_in', 'reason' => 'Kamera tidak berfungsi'] + self::INSIDE)->assertRedirect();
        $ev = AttendanceEvent::first();
        $this->assertSame(['pending', 'manual_request'], [$ev->status, $ev->method]);
        $admin = $this->employee('admin-kepegawaian');
        $this->actingAs($admin->user)->post("/monitor/events/{$ev->id}", ['decision' => 'reject'])->assertSessionHasErrors('review_notes');
        $this->post("/monitor/events/{$ev->id}", ['decision' => 'reject', 'review_notes' => 'Tidak berada di kantor'])->assertSessionHas('success');
        $this->assertDatabaseCount('attendance_records', 0);
    }

    public function test_enrollment_encrypts_template_and_reenrollment_needs_authorization(): void
    {
        $e = $this->employee();
        $this->fakeAi(['embedding' => array_fill(0, 128, 0.1)]);
        $this->punch($e, 'enrollment')->assertForbidden()->assertJson(['code' => 'consent']);
        $this->consent($e);
        $this->punch($e, 'enrollment')->assertOk();
        $raw = \DB::table('face_templates')->value('embedding');
        $this->assertStringNotContainsString('0.1', $raw);
        $this->assertCount(128, app(BiometricVault::class)->vectors($e->fresh())[0]);
        $this->punch($e, 'enrollment')->assertForbidden()->assertJson(['code' => 'already_enrolled']);
        $this->actingAs($this->user('admin-kepegawaian'))->post("/employees/{$e->id}/face-reset", ['change_reason' => 'Operasi wajah'])->assertSessionHas('success');
        $this->assertDatabaseCount('face_templates', 0);
        $this->punch($e, 'enrollment')->assertOk();

        // Template yang dipindahkan ke pegawai lain lewat database tidak dapat dipakai.
        $thief = $this->employee();
        \DB::table('face_templates')->update(['employee_id' => $thief->id]);
        $this->expectException(\RuntimeException::class);
        app(BiometricVault::class)->vectors($thief);
    }

    public function test_withdrawing_consent_erases_template(): void
    {
        $e = $this->enrolled();
        $this->actingAs($e->user)->post('/privacy/withdraw')->assertSessionHas('success');
        $this->assertDatabaseCount('face_templates', 0);
        $this->get('/attendance/live')->assertRedirect('/privacy');
    }

    public function test_late_early_and_tolerance(): void
    {
        $engine = app(AttendanceEngine::class);
        $e = $this->employee();
        foreach ([['2026-03-03 08:10:00', '2026-03-03 16:30:00', 0, 0, DayStatus::OnTime], ['2026-03-04 08:11:00', '2026-03-04 16:00:00', 11, 30, DayStatus::Late], ['2026-03-06 08:00:00', '2026-03-06 16:30:00', 0, 30, DayStatus::OnTime]] as [$in, $out, $late, $early, $status]) {
            $engine->record($e, 'check_in', now()->parse($in), ['method' => 'admin']);
            $this->travelTo($out);
            $engine->record($e, 'check_out', now(), ['method' => 'admin']);
            $r = AttendanceRecord::whereDate('work_date', substr($in, 0, 10))->first();
            $this->assertSame([$late, $early, $status], [$r->late_minutes, $r->early_minutes, $r->status], $in); // Jumat pulang 17.00
        }
    }

    public function test_overnight_shift_belongs_to_start_date(): void
    {
        $engine = app(AttendanceEngine::class);
        $e = $this->employee();
        $night = ShiftTemplate::create(['code' => 'M', 'name' => 'Malam', 'start_time' => '21:00', 'end_time' => '07:00', 'crosses_midnight' => true, 'late_tolerance_minutes' => 10, 'break_minutes' => 60]);
        EmployeeShift::create(['employee_id' => $e->id, 'date' => '2026-03-03', 'shift_template_id' => $night->id]);
        EmployeeShift::create(['employee_id' => $e->id, 'date' => '2026-03-04', 'is_off' => true]);
        $engine->record($e, 'check_in', now()->parse('2026-03-03 20:55:00'));
        $this->travelTo('2026-03-04 07:05:00');
        $engine->record($e, 'check_out', now());
        $r = AttendanceRecord::sole();
        $this->assertSame(['2026-03-03', '2026-03-04 07:05:00', 550, DayStatus::OnTime], [$r->work_date->toDateString(), $r->check_out_at->toDateTimeString(), $r->work_minutes, $r->status]);
        // Terlambat setelah tengah malam pun tetap milik shift tanggal sebelumnya.
        $f = $this->employee();
        EmployeeShift::create(['employee_id' => $f->id, 'date' => '2026-03-03', 'shift_template_id' => $night->id]);
        $engine->record($f, 'check_in', now()->parse('2026-03-04 00:30:00'));
        $this->assertSame(['2026-03-03', 210], [AttendanceRecord::where('employee_id', $f->id)->sole()->work_date->toDateString(), AttendanceRecord::where('employee_id', $f->id)->sole()->late_minutes]);
    }

    public function test_schedule_priority_holiday_ramadan_and_flex(): void
    {
        $e = $this->employee();
        $r = fn (string $d) => tap(app(AttendanceEngine::class)->schedules)->flush()->forDate($e->fresh(), now()->parse($d));
        $this->assertSame('08.00–16.30', $r('2026-03-05')->hours());
        $this->assertSame('08.00–17.00', $r('2026-03-06')->hours());
        $this->assertSame('off', $r('2026-03-07')->kind);
        WorkSchedule::create(['code' => 'RMD', 'name' => 'Ramadan', 'type' => 'ramadan', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '08:00', 'end_time' => '15:00', 'priority' => 10, 'valid_from' => '2026-03-04', 'valid_until' => '2026-03-05']);
        $this->assertSame('08.00–16.30', $r('2026-03-03')->hours());
        $this->assertSame('08.00–15.00', $r('2026-03-05')->hours());
        HolidayCalendar::create(['date' => '2026-03-05', 'name' => 'Libur uji']);
        $this->assertSame('holiday', $r('2026-03-05')->kind);

        $flex = WorkSchedule::create(['code' => 'FLX', 'name' => 'Fleksi', 'type' => 'flexible', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '07:30', 'end_time' => '15:30', 'flex_minutes' => 90]);
        $e->update(['work_schedule_id' => $flex->id]);
        app(AttendanceEngine::class)->schedules->flush();
        app(AttendanceEngine::class)->record($e->fresh(), 'check_in', now()->parse('2026-03-10 08:30:00'));
        $this->travelTo('2026-03-10 16:00:00');
        app(AttendanceEngine::class)->record($e->fresh(), 'check_out', now());
        $x = AttendanceRecord::sole();
        $this->assertSame([0, 30], [$x->late_minutes, $x->early_minutes]); // masuk 1 jam lebih lambat, pulang seharusnya 16.30
    }

    public function test_outside_window_and_unscheduled_day(): void
    {
        $e = $this->enrolled();
        $this->fakeAi();
        $this->travelTo('2026-03-03 04:00:00');
        $this->punch($e)->assertJson(['code' => 'outside_window']);
        $this->travelTo('2026-03-07 08:00:00');
        $this->punch($e)->assertJson(['code' => 'not_scheduled']);
    }

    public function test_closing_day_marks_absent_missing_and_wfh(): void
    {
        [$gone, $noOut, $wfh] = [$this->employee(), $this->employee(), $this->employee()];
        app(AttendanceEngine::class)->record($noOut, 'check_in', now());
        PermissionRequest::create(['request_no' => 'W', 'employee_id' => $wfh->id, 'kind' => 'wfh', 'start_date' => '2026-03-03', 'end_date' => '2026-03-03', 'reason' => 'x', 'status' => 'approved']);
        $this->travelTo('2026-03-04 01:00:00');
        $this->artisan('attendance:close', ['date' => '2026-03-03'])->assertSuccessful();
        $s = AttendanceRecord::pluck('status', 'employee_id');
        $this->assertSame([DayStatus::Absent, DayStatus::NoCheckOut, DayStatus::Wfh], [$s[$gone->id], $s[$noOut->id], $s[$wfh->id]]);
        $this->artisan('attendance:close', ['date' => '2026-03-03']); // idempoten
        $this->assertDatabaseCount('attendance_records', 3);
    }

    public function test_wfh_skips_polygon_and_impossible_travel_is_flagged(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $this->punch($e)->assertOk();
        PermissionRequest::create(['request_no' => 'W', 'employee_id' => $e->id, 'kind' => 'wfh', 'start_date' => '2026-03-03', 'end_date' => '2026-03-03', 'reason' => 'x', 'status' => 'approved']);
        $this->travelTo('2026-03-03 08:40:00');
        $this->punch($e, 'check_out', ['latitude' => -6.2, 'longitude' => 106.8, 'accuracy' => 10])->assertOk(); // Jakarta 40 menit kemudian
        $a = AnomalyDetection::firstWhere('type', 'impossible_travel');
        $this->assertSame('high', $a->risk_level);
        $this->actingAs($this->user('admin-kepegawaian'))->put("/anomalies/{$a->id}", ['status' => 'verified', 'reviewer_notes' => 'Diperiksa'])->assertSessionHasErrors('decision');
        $this->put("/anomalies/{$a->id}", ['status' => 'false_positive', 'reviewer_notes' => 'VPN lokasi kantor'])->assertSessionHas('success');
        $this->assertSame('false_positive', $a->fresh()->status);
    }

    public function test_device_binding_enforced(): void
    {
        $this->area();
        app(SettingStore::class)->put('attendance.device_binding', 'enforce');
        $e = $this->enrolled();
        $this->fakeAi();
        $this->withCookie('sa_device', str_repeat('a', 48));
        $this->punch($e)->assertOk();
        $this->travelTo('2026-03-03 16:40:00');
        $this->withCookie('sa_device', str_repeat('b', 48));
        $this->punch($e, 'check_out')->assertForbidden()->assertJson(['code' => 'device']);
        $d = $e->devices()->where('status', 'pending')->sole();
        $this->actingAs($this->user('admin-kepegawaian'))->put("/employees/{$e->id}/devices/{$d->id}", ['action' => 'approve']);
        $this->punch($e, 'check_out')->assertOk();
    }

    public function test_retention_purges_coordinates_but_keeps_attendance(): void
    {
        $this->area();
        $e = $this->enrolled();
        $this->fakeAi();
        $this->punch($e)->assertOk();
        $this->travel(366)->days();
        $this->artisan('attendance:purge')->assertSuccessful();
        $this->assertNull(AttendanceEvent::sole()->latitude);
        $this->assertDatabaseCount('attendance_records', 1);
        $this->assertDatabaseCount('attendance_verifications', 0);
    }

    public function test_dashboard_arrivals_are_relative_to_own_schedule_and_limited_to_scope(): void
    {
        $boss = $this->employee('pimpinan');
        $mine = $this->employee('pegawai', ['supervisor_id' => $boss->id]);
        $other = $this->employee();
        $start = app(ScheduleResolver::class)->forDate($mine, now())->start;
        $engine = app(AttendanceEngine::class);
        $this->travelTo($start->copy()->addMinutes(45));
        $engine->record($mine, 'check_in', $start->copy()->addMinutes(40));
        $engine->record($other, 'check_in', $start->copy()->subMinutes(5));

        $team = $this->actingAs($boss->user)->getJson('/dashboard/live')->assertOk()->json('today.arrivals');
        $this->assertSame([[$mine->name, 40, true]], array_map(fn ($a) => [$a['name'], $a['diff'], $a['late']], $team));
        $all = $this->actingAs($this->user('admin-kepegawaian'))->getJson('/dashboard/live')->assertOk()->json('today.arrivals');
        $this->assertSame([-5, 40], array_column($all, 'diff'));
    }
}
