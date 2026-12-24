<?php

namespace Database\Seeders;

use App\Models\AnomalyDetection;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\EmployeeShift;
use App\Models\EmployeeSupervisor;
use App\Models\EmployeeType;
use App\Models\GeofencePolygon;
use App\Models\Institution;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\OfficialTravelRequest;
use App\Models\OrganizationalUnit;
use App\Models\OvertimeRequest;
use App\Models\PermissionRequest;
use App\Models\RemunerationRule;
use App\Models\ShiftTemplate;
use App\Models\User;
use App\Models\WorkLocation;
use App\Models\WorkSchedule;
use App\Services\Approval\ApprovalEngine;
use App\Services\Attendance\AttendanceEngine;
use App\Services\Geo\Geometry;
use App\Services\SettingStore;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Data demo SINTETIS: nama dirangkai acak, institusi fiktif, koordinat contoh di Medan.
 * Tidak ada data wajah: demo tidak membuat template biometrik palsu.
 */
class DemoSeeder extends Seeder
{
    public const PASSWORD = 'DemoAbsensi2026';

    public static int $days = 30;

    private array $people = [];

    public function run(AttendanceEngine $engine): void
    {
        mt_srand(20261224);
        if (Employee::withTrashed()->exists()) {
            $this->command?->warn('Data pegawai sudah ada; seeder demo dilewati.');

            return;
        }
        Institution::query()->first()?->delete();
        Institution::create([
            'app_name' => 'SMART ATTENDANCE AI', 'name' => 'Institut Contoh Nusantara', 'address' => 'Jalan Contoh Nomor 1', 'city' => 'Medan', 'phone' => '(061) 000-0000', 'email' => 'info@example.org',
            'footer_text' => 'Data demo sintetis', 'login_headline' => 'Hadir tepat waktu, tercatat apa adanya.', 'login_subtext' => 'Absensi dengan kamera langsung, verifikasi wajah, dan batas wilayah kerja.',
            'report_signatory_name' => 'Nama Pejabat Contoh', 'report_signatory_title' => 'Kepala Biro Kepegawaian', 'report_signatory_nip' => '000000000000000000',
        ]);
        app(SettingStore::class)->forget();

        $units = $this->units();
        $areas = $this->areas();
        $this->schedules($units);
        $this->employees($units, $areas);
        $this->requests(app(ApprovalEngine::class));
        $this->attendance($engine, $areas);
        $this->anomalies();
        foreach ([
            ['MAKAN', 'Uang makan', 'allowance', 'tarif * hari_hadir', ['tarif' => 35000]], ['TRANSPORT', 'Uang transportasi', 'allowance', 'tarif * hari_hadir', ['tarif' => 20000]],
            ['KEHADIRAN', 'Tunjangan kehadiran', 'allowance', 'persen_hadir >= batas ? nominal : nominal * persen_hadir / 100', ['batas' => 95, 'nominal' => 500000]],
            ['LEMBUR', 'Upah lembur', 'allowance', 'tarif * jam_lembur', ['tarif' => 25000]], ['POT-TELAT', 'Potongan keterlambatan', 'deduction', 'tarif * menit_terlambat', ['tarif' => 500]], ['POT-ALPA', 'Potongan alpa', 'deduction', 'tarif * alpa', ['tarif' => 75000]],
        ] as $i => [$code, $name, $type, $formula, $p]) {
            RemunerationRule::create(['code' => $code, 'name' => $name, 'type' => $type, 'formula' => $formula, 'parameters' => $p, 'sequence' => $i + 1]);
        }
    }

    private function units(): array
    {
        $dep = collect([['AKD', 'Bidang Akademik'], ['UMM', 'Bidang Umum']])->mapWithKeys(fn ($d) => [$d[0] => Department::create(['code' => $d[0], 'name' => $d[1]])]);
        $out = [];
        foreach ([['REKTORAT', 'Rektorat', 'UMM', null], ['FTI', 'Fakultas Teknologi Informasi', 'AKD', null], ['FEB', 'Fakultas Ekonomi dan Bisnis', 'AKD', null], ['FIK', 'Fakultas Ilmu Kesehatan', 'AKD', null], ['PERPUS', 'Perpustakaan', 'AKD', null], ['SDM', 'Biro Kepegawaian', 'UMM', 'REKTORAT'], ['KEU', 'Biro Keuangan', 'UMM', 'REKTORAT'], ['UMUM', 'Biro Umum', 'UMM', 'REKTORAT'], ['LAB', 'Laboratorium Terpadu', 'AKD', 'FTI'], ['KLINIK', 'Klinik Pratama', 'AKD', 'FIK']] as [$code, $name, $d, $parent]) {
            $out[$code] = OrganizationalUnit::create(['code' => $code, 'name' => $name, 'department_id' => $dep[$d]->id, 'parent_id' => $parent ? $out[$parent]->id : null, 'type' => match (true) {
                str_starts_with($code, 'F') => 'Fakultas', in_array($code, ['SDM', 'KEU', 'UMUM'], true) => 'Biro', default => 'Unit'
            }]);
        }

        return $out;
    }

    private function areas(): array
    {
        $out = [];
        foreach ([
            ['KAMPUS', 'Kampus Utama', 'Kampus', [[98.6712, 3.5871], [98.6741, 3.5874], [98.6746, 3.5851], [98.6731, 3.5843], [98.6709, 3.5848]], '#0b6e4f', 'all'],
            ['REKTORAT', 'Gedung Rektorat', 'Gedung administrasi', [[98.6719, 3.5866], [98.6727, 3.5867], [98.6728, 3.5860], [98.6720, 3.5859]], '#1f5fa8', 'restricted'],
            ['PERPUS', 'Perpustakaan', 'Perpustakaan', [[98.6732, 3.5866], [98.6739, 3.5867], [98.6740, 3.5859], [98.6736, 3.5857], [98.6732, 3.5859]], '#a8561f', 'restricted'],
            ['KLINIK', 'Klinik Pratama', 'Fasilitas kesehatan', [[98.6756, 3.5893], [98.6766, 3.5894], [98.6767, 3.5885], [98.6757, 3.5884]], '#a32f4b', 'restricted'],
            ['CABANG', 'Kantor Cabang', 'Kantor cabang', [[98.6601, 3.5953], [98.6613, 3.5955], [98.6615, 3.5946], [98.6608, 3.5942], [98.6600, 3.5945]], '#6a5a1c', 'restricted'],
        ] as [$code, $name, $cat, $ring, $color, $mode]) {
            $loc = WorkLocation::create(['code' => $code, 'name' => $name, 'category' => $cat, 'address' => 'Alamat contoh']);
            $g = Geometry::normalize(['type' => 'Polygon', 'coordinates' => [$ring]]);
            $out[$code] = GeofencePolygon::create(['work_location_id' => $loc->id, 'name' => $name, 'geojson' => json_encode($g), 'area_m2' => Geometry::area($g), 'color' => $color, 'access_mode' => $mode, ...Geometry::bounds($g)]);
        }

        return $out;
    }

    private function schedules(array $units): void
    {
        WorkSchedule::where('code', 'REGULER')->firstOrFail();
        WorkSchedule::create(['code' => 'ENAM-HARI', 'name' => 'Senin–Sabtu', 'work_days' => [1, 2, 3, 4, 5, 6], 'start_time' => '08:00', 'end_time' => '15:00', 'effective_minutes' => 360, 'late_tolerance_minutes' => 10, 'unit_id' => $units['PERPUS']->id]);
        WorkSchedule::create(['code' => 'FLEKSI', 'name' => 'Fleksibel dosen', 'type' => 'flexible', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '07:30', 'end_time' => '15:30', 'flex_minutes' => 90, 'late_tolerance_minutes' => 5, 'effective_minutes' => 420]);
        $y = now()->year + 1;
        WorkSchedule::create(['code' => 'RAMADAN', 'name' => 'Ramadan (contoh, sesuaikan tanggalnya)', 'type' => 'ramadan', 'work_days' => [1, 2, 3, 4, 5], 'start_time' => '08:00', 'end_time' => '15:00', 'break_minutes' => 30, 'effective_minutes' => 390, 'priority' => 10, 'valid_from' => "$y-02-08", 'valid_until' => "$y-03-09", 'is_active' => false]);
        WorkSchedule::create(['code' => 'KLINIK', 'name' => 'Klinik nonshift', 'work_days' => [1, 2, 3, 4, 5, 6], 'start_time' => '07:30', 'end_time' => '14:30', 'effective_minutes' => 360, 'late_tolerance_minutes' => 10, 'unit_id' => $units['KLINIK']->id]);
        foreach ([['PAGI', 'Pagi', '07:00', '14:00', false, '#2f7d5b'], ['SIANG', 'Siang', '14:00', '21:00', false, '#b7791f'], ['MALAM', 'Malam', '21:00', '07:00', true, '#3b4c8c']] as [$code, $name, $s, $e, $x, $c]) {
            ShiftTemplate::create(['code' => $code, 'name' => $name, 'start_time' => $s, 'end_time' => $e, 'crosses_midnight' => $x, 'color' => $c, 'late_tolerance_minutes' => 10, 'checkin_open_minutes' => 60, 'checkin_close_minutes' => 120, 'checkout_close_minutes' => 180, 'effective_minutes' => $x ? 540 : 360]);
        }
    }

    private function employees(array $units, array $areas): void
    {
        $hash = Hash::make(self::PASSWORD);
        $user = function (string $name, string $username, string $role) use ($hash) {
            $u = new User(['name' => $name, 'username' => $username, 'email' => "$username@example.org"]);
            $u->setRawAttributes($u->getAttributes() + ['password' => $hash]);
            $u->save();
            $u->assignRole($role);

            return $u;
        };
        $user('Super Admin Demo', 'superadmin', 'super-admin');
        $user('Auditor Demo', 'auditor', 'auditor');

        $types = EmployeeType::pluck('id', 'code');
        $pos = EmployeePosition::pluck('id', 'code');
        $flex = WorkSchedule::where('code', 'FLEKSI')->value('id');
        $n = 0;
        $make = function (string $unit, string $position, ?Employee $boss, string $username, string $role, string $type) use (&$n, $user, $units, $types, $pos, $flex, $areas) {
            $n++;
            $name = $this->name($n);
            $e = Employee::create([
                'employee_number' => sprintf('PG-%04d', $n), 'nip' => sprintf('9%017d', $n), 'name' => $name, 'back_title' => $type === 'DOSEN' ? 'M.Sc.' : null, 'front_title' => $position === 'PIMPINAN' ? 'Dr.' : null,
                'email' => "$username@example.org", 'phone' => sprintf('0800%07d', $n), 'employment_status' => in_array($type, ['KONTRAK', 'OUTSOURCING'], true) ? 'Kontrak' : 'Tetap',
                'employee_type_id' => $types[$type], 'position_id' => $pos[$position], 'unit_id' => $units[$unit]->id, 'supervisor_id' => $boss?->id, 'second_supervisor_id' => $boss?->supervisor_id, 'approver_id' => $boss?->id,
                'work_schedule_id' => $type === 'DOSEN' ? $flex : null, 'joined_at' => now()->subDays(400 + $n * 11)->toDateString(), 'user_id' => $user($name, $username, $role)->id,
            ]);
            if ($boss) {
                EmployeeSupervisor::create(['employee_id' => $e->id, 'supervisor_id' => $boss->id, 'type' => 'direct', 'valid_from' => $e->joined_at]);
            }
            $e->profile()->create(['gender' => $n % 2 ? 'P' : 'L']);
            if (in_array($unit, ['PERPUS', 'KLINIK'], true)) {
                $e->locationAccess()->create(['geofence_polygon_id' => $areas[$unit]->id]);
            }
            // Kecenderungan tetap per orang supaya pola pada data demo dapat dipelajari model.
            $this->people[$e->id] = ['late' => [0.03, 0.05, 0.08, 0.12, 0.45][mt_rand(0, 4)], 'absent' => mt_rand(0, 40) === 0 ? 0.12 : 0.008];

            return $e;
        };

        $head = $make('REKTORAT', 'PIMPINAN', null, 'pimpinan01', 'pimpinan', 'DOSEN');
        $bosses = ['REKTORAT' => $head];
        $i = 1;
        foreach (array_diff(array_keys($units), ['REKTORAT']) as $code) {
            $parent = match ($code) {
                'LAB' => $bosses['FTI'], 'KLINIK' => $bosses['FIK'], default => $head
            };
            $bosses[$code] = $make($code, 'KEPALA', $parent, sprintf('pimpinan%02d', ++$i), 'pimpinan', str_starts_with($code, 'F') ? 'DOSEN' : 'PNS');
        }
        for ($a = 1; $a <= 3; $a++) {
            $make('SDM', 'KASUBBAG', $bosses['SDM'], "admin$a", 'admin-kepegawaian', 'PNS');
        }
        $codes = ['FTI', 'FTI', 'FEB', 'FEB', 'FIK', 'PERPUS', 'SDM', 'KEU', 'UMUM', 'LAB', 'KLINIK', 'REKTORAT'];
        for ($p = 1; $p <= 100; $p++) {
            $code = $codes[($p - 1) % 12];
            $type = str_starts_with($code, 'F') && $p % 2 ? 'DOSEN' : ['TENDIK', 'PNS', 'PPPK', 'TETAP', 'KONTRAK', 'OUTSOURCING', 'HONORER'][$p % 7];
            $make($code, 'STAF', $bosses[$code], sprintf('pegawai%03d', $p), 'pegawai', $type);
        }
        // Empat pegawai klinik memakai shift bergilir termasuk malam.
        $shifts = ShiftTemplate::pluck('id', 'code');
        $pattern = ['PAGI', 'PAGI', 'SIANG', 'SIANG', 'MALAM', 'MALAM', null, null];
        foreach (Employee::where('unit_id', $units['KLINIK']->id)->where('position_id', $pos['STAF'])->limit(4)->get() as $k => $e) {
            for ($d = -self::$days; $d <= 14; $d++) {
                $s = $pattern[(($d + self::$days) + $k * 2) % 8];
                EmployeeShift::create(['employee_id' => $e->id, 'date' => today()->addDays($d), 'shift_template_id' => $s ? $shifts[$s] : null, 'is_off' => ! $s]);
            }
        }
    }

    /** Pengajuan melewati mesin persetujuan yang sebenarnya, bukan disisipkan dengan status jadi. */
    private function requests(ApprovalEngine $approval): void
    {
        $staff = Employee::whereHas('user.roles', fn ($q) => $q->where('name', 'pegawai'))->with('user')->get()->shuffle(7)->values();
        $admin = User::where('username', 'admin1')->first();
        $leave = LeaveType::pluck('id', 'code');
        $weekday = function (int $offset): Carbon {
            $d = today()->addDays($offset);

            return $d->isWeekend() ? $d->previous(Carbon::FRIDAY) : $d;
        };
        $pdf = new \FPDF;
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', '', 12);
        $pdf->Cell(0, 10, 'Dokumen sintetis untuk data demo. Bukan surat medis.');
        Storage::disk('local')->put('demo/surat-contoh.pdf', $pdf->Output('S'));
        $no = 0;
        $submit = function (string $model, Employee $e, array $data, int $mode) use ($approval, $admin, &$no) {
            $row = $model::create($data + ['employee_id' => $e->id, 'request_no' => sprintf('DEMO-%04d', ++$no), 'reason' => 'Contoh alasan pengajuan']);
            auth()->setUser($e->user);
            try {
                $approval->submit($row);
            } catch (ValidationException) {
                $row->forceDelete();

                return;
            }
            // mode 0: menunggu atasan, 1: menunggu admin, 2: disetujui, 3: ditolak atasan
            for ($step = 0; $step < min($mode, 2); $step++) {
                $task = $row->tasks()->where('status', 'pending')->first();
                $user = $task->approver?->user ?? $admin;
                auth()->setUser($user);
                $approval->decide($task, $user, $mode !== 3, $mode === 3 ? 'Bertepatan dengan kegiatan unit' : null);
                if ($mode === 3) {
                    break;
                }
            }
            auth()->forgetUser();
        };
        foreach (range(0, 11) as $i) {
            $start = $weekday(-26 + $i * 3);
            $submit(LeaveRequest::class, $staff[$i], ['leave_type_id' => $leave[$i % 4 === 0 ? 'PENTING' : 'TAHUNAN'], 'start_date' => $start, 'end_date' => $start->copy()->addDays($i % 3)], $i < 8 ? 2 : $i % 4);
        }
        foreach (range(12, 15) as $i) {
            $start = $weekday(-20 + ($i - 12) * 5);
            $submit(LeaveRequest::class, $staff[$i], ['leave_type_id' => $leave['SAKIT'], 'start_date' => $start, 'end_date' => $start, 'document_path' => 'demo/surat-contoh.pdf', 'document_name' => 'surat-dokter-contoh.pdf'], 2);
        }
        foreach (['wfh', 'tidak_masuk', 'terlambat', 'wfa', 'pribadi', 'pulang_awal', 'wfh', 'tidak_masuk'] as $k => $kind) {
            $d = $weekday(-22 + $k * 3);
            $submit(PermissionRequest::class, $staff[16 + $k], ['kind' => $kind, 'start_date' => $d, 'end_date' => $d], $k < 6 ? 2 : $k - 6);
        }
        foreach (range(0, 5) as $k) {
            $d = $weekday(-18 + $k * 4);
            $submit(OfficialTravelRequest::class, $staff[24 + $k], ['kind' => $k % 2 ? 'perjalanan_dinas' : 'dinas_luar', 'destination' => ['Jakarta', 'Binjai', 'Pematangsiantar'][$k % 3], 'start_date' => $d, 'end_date' => $d->copy()->addDays($k % 2)], $k < 4 ? 2 : $k - 4);
        }
        foreach (range(0, 7) as $k) {
            $submit(OvertimeRequest::class, $staff[30 + $k], ['start_date' => $d = $weekday(-24 + $k * 3), 'end_date' => $d, 'start_time' => '16:30', 'end_time' => '19:00'], $k < 7 ? 2 : 0);
        }
    }

    private function attendance(AttendanceEngine $engine, array $areas): void
    {
        $engine->schedules->flush();
        $employees = Employee::with(['unit', 'subunit'])->get();
        $overtime = OvertimeRequest::where('status', 'approved')->get()->keyBy(fn ($o) => $o->employee_id.'|'.$o->start_date->toDateString());
        $now = now();
        for ($i = self::$days; $i >= 0; $i--) {
            $date = today()->subDays($i);
            foreach ($employees as $e) {
                $day = $engine->schedules->forDate($e, $date);
                $covered = collect([LeaveRequest::class, OfficialTravelRequest::class])->contains(fn ($m) => $engine->approvedOn($m, $e, $date)->exists())
                    || $engine->approvedOn(PermissionRequest::class, $e, $date)->whereIn('kind', ['tidak_masuk', 'pribadi'])->exists();
                $p = $this->people[$e->id];
                if ($day->isWork() && ! $covered && ! $this->chance($p['absent'])) {
                    $late = $this->chance(min(0.9, $p['late'] * ($date->isMonday() ? 2.2 : 1)));
                    $in = $day->start->copy()->addMinutes($late ? mt_rand(12, 55) + $day->rule('flex_minutes') : mt_rand(-28, 7))->addSeconds(mt_rand(0, 59));
                    $out = $day->end->copy()->addMinutes($this->chance(0.04) ? -mt_rand(15, 70) : mt_rand(1, 35) + max(0, $day->rule('flex_minutes') ? (int) $day->start->diffInMinutes($in, false) : 0));
                    if ($overtime->has($e->id.'|'.$date->toDateString())) {
                        $out = $day->end->copy()->addMinutes(mt_rand(95, 155));
                    }
                    $record = AttendanceRecord::firstOrCreate(['employee_id' => $e->id, 'work_date' => $date->toDateString()], ['status' => 'menunggu_verifikasi']);
                    $area = $areas[$e->unit->code] ?? $areas['KAMPUS'];
                    if ($in->lte($now) && ! $this->chance(0.008)) {
                        $this->event($e, $record, 'check_in', $in, $area);
                    }
                    if ($out->lte($now) && ! $this->chance(0.012)) {
                        $this->event($e, $record, 'check_out', $out, $area);
                    }
                }
                $engine->syncDay($e, $date);
            }
        }
        // Beberapa koreksi absensi, termasuk yang masih menunggu.
        $approval = app(ApprovalEngine::class);
        foreach (AttendanceRecord::with('employee.user')->where('status', 'tidak_absen_pulang')->limit(4)->get() as $k => $r) {
            auth()->setUser($r->employee->user);
            $c = AttendanceCorrection::create(['employee_id' => $r->employee_id, 'request_no' => sprintf('DEMO-K%03d', $k + 1), 'start_date' => $r->work_date, 'end_date' => $r->work_date, 'requested_out' => $r->scheduled_out, 'reason' => 'Lupa absen pulang karena rapat selesai terlambat']);
            $approval->submit($c);
            if ($k < 2) {
                foreach ([1, 2] as $_) {
                    $task = $c->tasks()->where('status', 'pending')->first();
                    $u = $task->approver?->user ?? User::where('username', 'admin2')->first();
                    auth()->setUser($u);
                    $approval->decide($task, $u, true, null);
                }
            }
            auth()->forgetUser();
        }
    }

    private function event(Employee $e, AttendanceRecord $record, string $type, Carbon $at, GeofencePolygon $area): void
    {
        $g = $area->geometry();
        do {
            $lat = $area->min_lat + mt_rand() / mt_getrandmax() * ($area->max_lat - $area->min_lat);
            $lng = $area->min_lng + mt_rand() / mt_getrandmax() * ($area->max_lng - $area->min_lng);
        } while (! Geometry::contains($g, $lat, $lng));
        AttendanceEvent::create([
            'receipt_no' => 'DEMO-'.strtoupper(Str::random(12)), 'attendance_record_id' => $record->id, 'employee_id' => $e->id, 'type' => $type, 'occurred_at' => $at,
            'latitude' => round($lat, 7), 'longitude' => round($lng, 7), 'accuracy' => mt_rand(4, 38), 'geofence_polygon_id' => $area->id, 'geofence_result' => 'inside', 'distance_m' => 0,
            'method' => 'simulation', 'status' => 'accepted',
        ]);
    }

    private function anomalies(): void
    {
        $e = Employee::whereHas('user.roles', fn ($q) => $q->where('name', 'pegawai'))->inRandomOrder(3)->limit(9)->get();
        $reviewer = User::where('username', 'admin1')->value('id');
        foreach ([
            ['impossible_travel', 'high', 'Berpindah 412 km dalam 25 mnt (sekitar 989 km/jam).', ['distance_m' => 412000, 'speed_kmh' => 989], 'open'], ['mock_location', 'medium', 'Koordinat sama persis hingga digit terakhir pada 6 absensi lain dalam 14 hari.', ['identical' => 6], 'under_review'],
            ['shared_device', 'medium', 'Perangkat ini dipakai 2 akun pegawai dalam 30 hari terakhir.', ['accounts' => 2, 'device' => 'Chrome di Android'], 'open'], ['liveness_failed', 'medium', 'Pemeriksaan liveness gagal (2 kali dalam 24 jam).', ['liveness' => 0.31], 'false_positive'],
            ['face_mismatch', 'high', 'Wajah di kamera tidak cocok dengan template pegawai (3 kali dalam 24 jam).', ['similarity' => 0.18], 'verified'], ['clock_skew', 'low', 'Jam perangkat berbeda 14 menit dari jam server.', ['skew_seconds' => 840], 'open'],
            ['new_device', 'low', 'Absensi dari perangkat yang belum pernah dipakai pegawai ini.', ['device' => 'Safari di iOS'], 'open'], ['repeated_failure', 'medium', 'Verifikasi gagal 5 kali dalam satu jam.', ['failures' => 5], 'false_positive'], ['gps_accuracy', 'low', 'Akurasi GPS 180 m melampaui batas kebijakan.', ['accuracy' => 180], 'open'],
        ] as $i => [$type, $risk, $why, $evidence, $status]) {
            $done = in_array($status, ['verified', 'false_positive'], true);
            AnomalyDetection::create([
                'code' => sprintf('DEMO-AN-%03d', $i + 1), 'employee_id' => $e[$i]->id, 'occurred_at' => now()->subDays($i * 3)->setTime(8, 5 + $i), 'type' => $type, 'risk_level' => $risk, 'explanation' => '[Simulasi] '.$why, 'evidence' => $evidence + ['simulasi' => true], 'status' => $status,
                'reviewer_id' => $status === 'open' ? null : $reviewer, 'reviewed_at' => $done ? now()->subDays($i * 3 - 1) : null, 'reviewer_notes' => $done ? 'Sudah dikonfirmasi kepada pegawai dan atasannya.' : null, 'decision' => $status === 'verified' ? 'Pembinaan lisan oleh atasan' : null,
            ]);
        }
    }

    private function chance(float $p): bool
    {
        return mt_rand() / mt_getrandmax() < $p;
    }

    private function name(int $n): string
    {
        $first = ['Adi', 'Bunga', 'Candra', 'Dewi', 'Eka', 'Fitri', 'Gilang', 'Hana', 'Indra', 'Julia', 'Krisna', 'Lestari', 'Mahesa', 'Nadia', 'Oka', 'Puspita', 'Raka', 'Sari', 'Teguh', 'Utami', 'Vino', 'Wulan', 'Yoga', 'Zahra'];
        $last = ['Pratama', 'Anggraini', 'Saputra', 'Maharani', 'Wijaya', 'Kusuma', 'Permana', 'Rahayu', 'Santoso', 'Puspitasari', 'Nugroho', 'Handayani', 'Hidayat', 'Safitri', 'Gunawan', 'Wardani', 'Setiawan', 'Kartika', 'Firmansyah'];

        return $first[$n % 24].' '.$last[($n * 7) % 19];
    }
}
