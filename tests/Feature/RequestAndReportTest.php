<?php

namespace Tests\Feature;

use App\Enums\DayStatus;
use App\Models\ApprovalDelegation;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OvertimeRequest;
use App\Models\PermissionRequest;
use App\Models\RemunerationPeriod;
use App\Models\RemunerationRule;
use App\Models\ScoringPolicy;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Metrics\AttendanceMetrics;
use App\Services\Metrics\DisciplineScorer;
use App\Services\Metrics\FormulaEngine;
use App\Services\Report\ReportCatalog;
use App\Services\System\BackupService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class RequestAndReportTest extends TestCase
{
    private Employee $boss;

    private Employee $staff;

    private Employee $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->boss = $this->employee('pimpinan');
        $this->staff = $this->employee('pegawai', ['supervisor_id' => $this->boss->id]);
        $this->admin = $this->employee('admin-kepegawaian');
    }

    private function leave(array $x = []): LeaveRequest
    {
        $type = LeaveType::firstWhere('code', 'TAHUNAN');
        $this->actingAs($this->staff->user)->post('/requests/leave', $x + ['leave_type_id' => $type->id, 'start_date' => '2026-03-05', 'end_date' => '2026-03-09', 'reason' => 'Acara keluarga'])->assertSessionHasNoErrors();

        return LeaveRequest::latest('id')->first();
    }

    private function decide($request, Employee $by, string $d = 'approve', ?string $notes = null)
    {
        return $this->actingAs($by->user)->post('/approvals/'.$request->tasks()->where('status', 'pending')->value('id'), ['decision' => $d, 'notes' => $notes]);
    }

    public function test_leave_flows_supervisor_then_hr_and_updates_balance_and_days(): void
    {
        $r = $this->leave();
        $this->assertSame(['pending', 3], [$r->status, $r->working_days]); // Kamis, Jumat, Senin
        $this->assertSame(1, $this->boss->user->notifications()->count());
        $this->decide($r, $this->admin)->assertForbidden(); // belum giliran admin
        $this->decide($r, $this->boss, notes: 'Silakan')->assertRedirect();
        $this->assertSame('pending', $r->fresh()->status);
        $this->decide($r, $this->boss)->assertForbidden();
        $this->decide($r, $this->admin)->assertRedirect();
        $this->assertSame('approved', $r->fresh()->status);
        $this->assertSame(9, LeaveBalance::sole()->remaining());
        $this->assertSame(['cuti', 'cuti', 'cuti', 'tidak_dijadwalkan', 'tidak_dijadwalkan'], AttendanceRecord::orderByRaw("status = 'tidak_dijadwalkan'")->get()->map(fn ($x) => $x->status->value)->all());
        $h = $r->approvals()->get();
        $this->assertSame(['submitted', 'approved', 'approved'], $h->pluck('action')->all());
        $this->assertSame(['Silakan', $this->boss->user_id], [$h[1]->notes, $h[1]->user_id]);

        // Pembatalan oleh admin mengembalikan saldo dan status hari.
        $this->actingAs($this->admin->user)->post("/requests/leave/{$r->id}/cancel")->assertSessionHas('success');
        $this->assertSame(12, LeaveBalance::sole()->remaining());
        $this->assertSame(0, AttendanceRecord::where('status', 'cuti')->count());
    }

    public function test_rejection_requires_note_and_stops_flow(): void
    {
        $r = $this->leave();
        $this->decide($r, $this->boss, 'reject')->assertSessionHasErrors('notes');
        $this->decide($r, $this->boss, 'reject', 'Jadwal padat')->assertRedirect();
        $this->assertSame(['rejected', 0], [$r->fresh()->status, $r->tasks()->where('status', 'pending')->count()]);
        $this->assertDatabaseCount('attendance_records', 0);
    }

    public function test_leave_rules(): void
    {
        $t = LeaveType::pluck('id', 'code');
        $this->actingAs($this->staff->user);
        $post = fn ($x) => $this->post('/requests/leave', $x + ['reason' => 'Alasan cukup']);
        $post(['leave_type_id' => $t['TAHUNAN'], 'start_date' => '2026-03-05', 'end_date' => '2026-04-05'])->assertSessionHasErrors('end_date');
        $post(['leave_type_id' => $t['TAHUNAN'], 'start_date' => '2026-03-07', 'end_date' => '2026-03-08'])->assertSessionHasErrors('start_date');
        $post(['leave_type_id' => $t['SAKIT'], 'start_date' => '2026-03-05', 'end_date' => '2026-03-05'])->assertSessionHasErrors('document');
        $this->assertDatabaseCount('leave_requests', 0);
        $this->leave();
        $post(['leave_type_id' => $t['TAHUNAN'], 'start_date' => '2026-03-06', 'end_date' => '2026-03-06'])->assertSessionHasErrors('start_date'); // tumpang tindih
    }

    public function test_delegate_and_missing_supervisor(): void
    {
        $delegate = $this->employee();
        $r = $this->leave();
        $this->decide($r, $delegate)->assertForbidden();
        ApprovalDelegation::create(['delegator_id' => $this->boss->id, 'delegate_id' => $delegate->id, 'valid_from' => '2026-03-01', 'valid_until' => '2026-03-31']);
        $this->decide($r, $delegate)->assertRedirect();
        $this->assertSame($this->boss->id, $r->approvals()->where('action', 'approved')->value('on_behalf_of'));

        $orphan = $this->employee();
        $this->actingAs($orphan->user)->post('/requests/overtime', ['start_date' => '2026-03-03', 'start_time' => '16:30', 'end_time' => '18:30', 'reason' => 'Tutup buku'])->assertSessionHasNoErrors();
        $o = OvertimeRequest::sole();
        $this->assertSame(['skipped', 'pending'], $o->tasks()->pluck('status')->all());
        $this->decide($o, $this->admin);
        $this->assertSame(['approved', 120], [$o->fresh()->status, $o->fresh()->approved_minutes]);
    }

    public function test_nobody_approves_their_own_request(): void
    {
        $this->actingAs($this->admin->user)->post('/requests/permission', ['kind' => 'pribadi', 'start_date' => '2026-03-05', 'end_date' => '2026-03-05', 'reason' => 'Urusan pribadi']);
        $r = PermissionRequest::sole();
        $this->decide($r, $this->admin)->assertForbidden();
        $this->decide($r, $this->employee('admin-kepegawaian'))->assertRedirect();
        $this->assertSame('approved', $r->fresh()->status);
    }

    public function test_correction_replaces_event_and_keeps_original(): void
    {
        $engine = app(AttendanceEngine::class);
        $engine->record($this->staff, 'check_in', now()->setTime(9, 0));
        $this->travelTo('2026-03-04 08:00:00');
        $this->actingAs($this->staff->user)->post('/requests/correction', ['start_date' => '2026-03-03', 'in_time' => '08:00', 'out_time' => '16:30', 'reason' => 'Mesin sempat gangguan'])->assertSessionHasNoErrors();
        $c = AttendanceCorrection::sole();
        $this->decide($c, $this->boss);
        $this->decide($c, $this->admin);
        $r = AttendanceRecord::sole();
        $this->assertSame([DayStatus::OnTime, true, '08:00', '16:30'], [$r->status, $r->is_corrected, $r->check_in_at->format('H:i'), $r->check_out_at->format('H:i')]);
        $this->assertSame(['rejected', 'accepted', 'accepted'], $r->events()->orderBy('id')->pluck('status')->all());
        $this->assertSame('2026-03-03 09:00:00', $c->fresh()->before['check_in_at']);
        $this->assertTrue(AuditLog::where('event', 'request.approved')->exists());
    }

    public function test_overtime_never_exceeds_approval(): void
    {
        $o = OvertimeRequest::create(['request_no' => 'O', 'employee_id' => $this->staff->id, 'start_date' => '2026-03-03', 'end_date' => '2026-03-03', 'start_time' => '16:30', 'end_time' => '18:00', 'reason' => 'x', 'status' => 'approved', 'approved_minutes' => 90]);
        $engine = app(AttendanceEngine::class);
        $engine->record($this->staff, 'check_in', now());
        $this->travelTo('2026-03-03 20:00:00');
        $engine->record($this->staff, 'check_out', now());
        $this->assertSame(90, AttendanceRecord::sole()->overtime_minutes);
        $o->update(['status' => 'cancelled']);
        $this->assertSame(0, $engine->syncDay($this->staff, now())->overtime_minutes);
    }

    public function test_documents_are_private(): void
    {
        Storage::fake('local');
        $r = $this->leave(['document' => UploadedFile::fake()->image('surat.png')]);
        $this->get("/requests/leave/{$r->id}/document")->assertOk();
        $this->actingAs($this->boss->user)->get("/requests/leave/{$r->id}/document")->assertOk();
        $this->actingAs($this->employee()->user)->get("/requests/leave/{$r->id}/document")->assertForbidden();
        $this->actingAs($this->employee('pimpinan')->user)->get("/requests/leave/{$r->id}")->assertForbidden();
    }

    private function month(): void
    {
        foreach ([['2026-03-02', 'hadir', 0, 450], ['2026-03-03', 'terlambat', 20, 430], ['2026-03-04', 'alpa', 0, 0], ['2026-03-05', 'cuti', 0, 0], ['2026-03-07', 'tidak_dijadwalkan', 0, 0]] as [$d, $s, $late, $work]) {
            AttendanceRecord::create(['employee_id' => $this->staff->id, 'work_date' => $d, 'status' => $s, 'late_minutes' => $late, 'work_minutes' => $work]);
        }
    }

    public function test_metrics_score_and_formula_safety(): void
    {
        $this->month();
        $m = app(AttendanceMetrics::class)->forPeriod(now()->startOfMonth(), now()->endOfMonth())[$this->staff->id];
        $this->assertSame([4, 2, 1, 1, 1, 50.0, 75.0], [$m['hari_kerja'], $m['hari_hadir'], $m['terlambat'], $m['alpa'], $m['cuti'], $m['persen_hadir'], $m['persen_sah']]);
        $this->assertEqualsWithDelta(75 - 5 - 1 - 0.4, app(DisciplineScorer::class)->score($m), 0.001);
        $f = app(FormulaEngine::class);
        $this->assertSame(2.0, $f->evaluate('alpa > 0 ? max(1, 2) : 0', ['alpa' => 1]));
        foreach (['constant("PHP_VERSION")', 'system("ls")', 'tidak_ada + 1', '1 / 0', '"teks"'] as $bad) {
            $this->assertNotNull($f->check($bad), $bad);
        }
        $this->actingAs($this->user('super-admin'))->post('/master/scoring', ['code' => 'B', 'name' => 'B', 'formula' => 'salah *', 'weights' => ''])->assertSessionHasErrors('formula');
        $this->post('/master/scoring', ['code' => 'B', 'name' => 'B', 'formula' => 'persen_hadir * k', 'weights' => 'k = 0,5', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(1, ScoringPolicy::where('is_active', true)->count());
    }

    public function test_all_reports_build_and_export(): void
    {
        $this->month();
        $admin = $this->user('super-admin');
        $this->actingAs($admin);
        $keys = app(ReportCatalog::class)->groupsFor($admin)->flatten(1)->pluck('key');
        $this->assertCount(21, $keys);
        foreach ($keys as $k) {
            $this->get("/reports/$k?from=2026-03-01&until=2026-03-31")->assertOk();
            foreach (['pdf' => '%PDF', 'xlsx' => 'PK', 'csv' => "\xEF\xBB\xBF"] as $format => $magic) {
                $res = $this->get("/reports/$k/export/$format?from=2026-03-01&until=2026-03-31")->assertOk();
                $body = $res->baseResponse instanceof StreamedResponse ? $res->streamedContent() : $res->getContent();
                $this->assertStringStartsWith($magic, $body, "$k.$format");
            }
        }
        $this->get('/reports/monthly/export/print?from=2026-03-01&until=2026-03-31')->assertSee($this->staff->name)->assertSee('Institusi Uji');
        $this->assertSame(64, AuditLog::where('event', 'report.exported')->count());
        $this->actingAs($this->staff->user)->get('/reports/personal?month=2026-03')->assertOk();
        $this->get('/reports/monthly')->assertForbidden();
    }

    public function test_spreadsheet_formula_injection_is_neutralised(): void
    {
        $this->staff->update(['name' => '=HYPERLINK("http://jahat")']);
        $this->month();
        $csv = $this->actingAs($this->user('super-admin'))->get('/reports/monthly/export/csv?from=2026-03-01&until=2026-03-31')->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_remuneration_simulation_approval_and_lock(): void
    {
        $this->month();
        RemunerationRule::create(['code' => 'M', 'name' => 'Makan', 'type' => 'allowance', 'formula' => 'tarif * hari_hadir', 'parameters' => ['tarif' => 35000]]);
        RemunerationRule::create(['code' => 'A', 'name' => 'Alpa', 'type' => 'deduction', 'formula' => 'tarif * alpa', 'parameters' => ['tarif' => 50000]]);
        $sa = $this->user('super-admin');
        $this->actingAs($sa)->post('/remuneration/simulate', ['period' => '2026-03'])->assertRedirect();
        $p = RemunerationPeriod::sole();
        $this->assertSame('20000.00', $p->results()->sole()->net);
        $this->post("/remuneration/{$p->id}/submit");
        $this->post("/remuneration/{$p->id}/decide", ['decision' => 'approve'])->assertSessionHasErrors('period'); // pengaju tidak boleh menyetujui sendiri
        $this->actingAs($this->user('super-admin'))->post("/remuneration/{$p->id}/decide", ['decision' => 'approve'])->assertSessionHas('success');
        $this->post('/remuneration/simulate', ['period' => '2026-03'])->assertSessionHasErrors('period');
        $this->assertSame('approved', $p->fresh()->status);
    }

    public function test_backup_and_restore_round_trip(): void
    {
        // Restore memakai DDL yang mengakhiri transaksi, jadi hanya pembuatan dan verifikasi tanda tangan yang diuji di sini.
        $s = app(BackupService::class);
        $b = $s->create();
        $path = $s->path($b);
        $sql = gzdecode(file_get_contents($path));
        $this->assertStringContainsString('CREATE TABLE `attendance_records`', $sql);
        $this->assertStringContainsString($this->staff->nip, $sql);
        file_put_contents($path, gzencode($sql.'-- diubah'));
        try {
            $s->restore($b);
            $this->fail('Berkas yang diubah harus ditolak');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Tanda tangan', $e->getMessage());
        } finally {
            array_map('unlink', glob($path.'*'));
        }
    }
}
