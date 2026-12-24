<?php

namespace App\Services\Report;

use App\Models\AnomalyDetection;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OfficialTravelRequest;
use App\Models\OvertimeRequest;
use App\Models\PermissionRequest;
use App\Models\RemunerationResult;
use App\Models\User;
use App\Services\Metrics\AttendanceMetrics;
use App\Services\Metrics\DisciplineScorer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Katalog 21 laporan. Setiap laporan menghasilkan kolom dan baris yang sama untuk layar, PDF, Excel, dan CSV. */
class ReportCatalog
{
    /** kunci => [judul, kelompok, rentang bawaan, keterangan, hak akses tambahan?] */
    private const REPORTS = [
        'daily' => ['Absensi Harian', 'Kehadiran', 'day', 'Jam masuk, pulang, dan status setiap pegawai per hari.'],
        'weekly' => ['Absensi Mingguan', 'Kehadiran', 'week', 'Rekap per pegawai selama satu pekan.'],
        'monthly' => ['Absensi Bulanan', 'Kehadiran', 'month', 'Rekap per pegawai selama satu bulan.'],
        'yearly' => ['Absensi Tahunan', 'Kehadiran', 'year', 'Rekap per pegawai selama satu tahun.'],
        'employee' => ['Absensi per Pegawai', 'Kehadiran', 'month', 'Rincian harian satu pegawai. Pilih pegawai pada filter.'],
        'unit' => ['Absensi per Unit', 'Perbandingan', 'month', 'Rekap gabungan setiap unit kerja.'],
        'position' => ['Absensi per Jabatan', 'Perbandingan', 'month', 'Rekap gabungan setiap jabatan.'],
        'location' => ['Absensi per Lokasi', 'Perbandingan', 'month', 'Jumlah kejadian absensi pada setiap area GPS.'],
        'late' => ['Keterlambatan', 'Disiplin', 'month', 'Seluruh kejadian terlambat beserta menitnya.'],
        'early' => ['Pulang Cepat', 'Disiplin', 'month', 'Seluruh kejadian pulang sebelum waktunya.'],
        'absent' => ['Alpa', 'Disiplin', 'month', 'Ketidakhadiran tanpa keterangan.'],
        'discipline' => ['Kedisiplinan', 'Disiplin', 'month', 'Skor menurut kebijakan penilaian yang aktif.'],
        'leave' => ['Cuti', 'Pengajuan', 'month', 'Pengajuan cuti selain sakit.'],
        'permission' => ['Izin', 'Pengajuan', 'month', 'Pengajuan izin dan kerja jarak jauh.'],
        'sick' => ['Sakit', 'Pengajuan', 'month', 'Pengajuan cuti sakit.'],
        'travel' => ['Dinas Luar', 'Pengajuan', 'month', 'Dinas luar dan perjalanan dinas.'],
        'overtime' => ['Lembur', 'Pengajuan', 'month', 'Lembur yang diajukan dan menit yang terlaksana.'],
        'hours' => ['Jam Kerja Efektif', 'Jam kerja', 'month', 'Total dan rata-rata jam kerja per pegawai.'],
        'anomaly' => ['Anomali AI', 'Pemeriksaan', 'month', 'Anomali beserta status pemeriksaannya.', 'anomalies.view'],
        'audit' => ['Audit Log', 'Pemeriksaan', 'month', 'Aktivitas penting pengguna.', 'audit.view'],
        'remuneration' => ['Rekapitulasi Remunerasi', 'Remunerasi', 'month', 'Hasil perhitungan yang sudah disetujui.', 'remuneration.view'],
    ];

    public function __construct(private readonly AttendanceMetrics $metrics, private readonly DisciplineScorer $scorer) {}

    public function definition(string $key): ?array
    {
        $r = self::REPORTS[$key] ?? null;

        return $r ? array_filter(['key' => $key, 'title' => $r[0], 'group' => $r[1], 'span' => $r[2], 'hint' => $r[3], 'permission' => $r[4] ?? null]) : null;
    }

    public function groupsFor(User $user): Collection
    {
        return collect(array_keys(self::REPORTS))->map(fn ($k) => $this->definition($k))->filter(fn ($d) => ! isset($d['permission']) || $user->can($d['permission']))->groupBy('group');
    }

    /** @return array{columns:list<string>,rows:list<list<mixed>>,numeric:list<int>} */
    public function build(string $key, array $f, User $user): array
    {
        $scope = Employee::withTrashed()->visibleTo($user)
            ->when($f['unit'], fn ($q, $v) => $q->where(fn ($w) => $w->where('unit_id', $v)->orWhere('subunit_id', $v)))
            ->when($f['position'], fn ($q, $v) => $q->where('position_id', $v))->when($f['employee'], fn ($q, $v) => $q->where('employees.id', $v));

        return match ($key) {
            'daily', 'employee' => $this->days($scope, $f, $key === 'employee'),
            'weekly', 'monthly', 'yearly' => $this->recap($scope, $f),
            'unit' => $this->grouped($scope, $f, 'unit', 'Unit Kerja'),
            'position' => $this->grouped($scope, $f, 'position', 'Jabatan'),
            'location' => $this->locations($scope, $f),
            'late' => $this->records($scope, $f, fn ($q) => $q->where('late_minutes', '>', 0), ['Jadwal Masuk' => fn ($r) => $r->scheduled_in?->format('H.i'), 'Jam Masuk' => fn ($r) => $r->check_in_at?->format('H.i'), 'Terlambat (menit)' => fn ($r) => $r->late_minutes]),
            'early' => $this->records($scope, $f, fn ($q) => $q->where('early_minutes', '>', 0), ['Jadwal Pulang' => fn ($r) => $r->scheduled_out?->format('H.i'), 'Jam Pulang' => fn ($r) => $r->check_out_at?->format('H.i'), 'Lebih Awal (menit)' => fn ($r) => $r->early_minutes]),
            'absent' => $this->records($scope, $f, fn ($q) => $q->where('attendance_records.status', 'alpa'), ['Jadwal' => fn ($r) => $r->schedule_name]),
            'discipline' => $this->discipline($scope, $f),
            'leave' => $this->requests(LeaveRequest::whereHas('leaveType', fn ($q) => $q->withTrashed()->where('attendance_status', 'cuti'))->with(['leaveType' => fn ($q) => $q->withTrashed()]), $scope, $f, ['Hari Kerja' => fn ($r) => $r->working_days]),
            'sick' => $this->requests(LeaveRequest::whereHas('leaveType', fn ($q) => $q->withTrashed()->where('attendance_status', 'sakit'))->with(['leaveType' => fn ($q) => $q->withTrashed()]), $scope, $f, ['Hari Kerja' => fn ($r) => $r->working_days]),
            'permission' => $this->requests(PermissionRequest::query(), $scope, $f),
            'travel' => $this->requests(OfficialTravelRequest::query(), $scope, $f),
            'overtime' => $this->overtime($scope, $f),
            'hours' => $this->hours($scope, $f),
            'anomaly' => $this->anomalies($scope, $f),
            'audit' => $this->audit($f),
            'remuneration' => $this->remuneration($scope, $f),
        };
    }

    private function out(array $columns, iterable $rows, array $numeric = []): array
    {
        $rows = $rows instanceof Collection ? $rows->values()->all() : (is_array($rows) ? array_values($rows) : iterator_to_array($rows, false));

        return ['columns' => $columns, 'rows' => $rows, 'numeric' => $numeric];
    }

    private function people(Builder $scope): Collection
    {
        return (clone $scope)->with(['unit', 'position'])->orderBy('name')->get()->keyBy('id');
    }

    private function days(Builder $scope, array $f, bool $single): array
    {
        $rows = AttendanceRecord::with(['employee' => fn ($q) => $q->withTrashed()->with('unit')])->join('employees', 'employees.id', '=', 'attendance_records.employee_id')->whereIn('attendance_records.employee_id', (clone $scope)->select('employees.id'))
            ->whereDate('work_date', '>=', $f['from'])->whereDate('work_date', '<=', $f['until'])->orderBy('work_date')->orderBy('employees.name')->select('attendance_records.*')->get();
        $cols = ['Tanggal', 'Jadwal', 'Masuk', 'Pulang', 'Terlambat (mnt)', 'Pulang Cepat (mnt)', 'Jam Kerja', 'Lembur (mnt)', 'Status', 'Keterangan'];
        $line = fn ($r) => [$r->work_date->translatedFormat('D, d/m/Y'), $r->scheduled_in ? $r->scheduled_in->format('H.i').'–'.$r->scheduled_out->format('H.i') : ($r->schedule_name ?? '–'), $r->check_in_at?->format('H.i') ?? '–', $r->check_out_at?->format('H.i') ?? '–', $r->late_minutes, $r->early_minutes, round($r->work_minutes / 60, 2), $r->overtime_minutes, $r->status->label(), $r->is_corrected ? 'Koreksi disetujui' : ''];

        return $single && $f['employee']
            ? $this->out($cols, $rows->map($line), [4, 5, 6, 7])
            : $this->out(['Nama', 'NIP', 'Unit', ...$cols], $rows->map(fn ($r) => [$r->employee->name, $r->employee->nip ?? $r->employee->employee_number, $r->employee->unit?->name, ...$line($r)]), [7, 8, 9, 10]);
    }

    private function recap(Builder $scope, array $f): array
    {
        $m = $this->metrics->forPeriod($f['from'], $f['until'], $scope);

        return $this->out(['Nama', 'NIP', 'Unit', 'Hari Kerja', 'Hadir', 'Terlambat', 'Menit Terlambat', 'Pulang Cepat', 'Izin', 'Sakit', 'Cuti', 'Dinas', 'Alpa', 'Jam Kerja', 'Lembur (jam)', '% Hadir'],
            $this->people($scope)->filter(fn ($e) => isset($m[$e->id]))->map(function ($e) use ($m) {
                $x = $m[$e->id];

                return [$e->name, $e->nip ?? $e->employee_number, $e->unit?->name, $x['hari_kerja'], $x['hari_hadir'], $x['terlambat'], $x['menit_terlambat'], $x['pulang_cepat'], $x['izin'], $x['sakit'], $x['cuti'], $x['dinas'], $x['alpa'], $x['jam_kerja'], $x['jam_lembur'], $x['persen_hadir']];
            }), range(3, 15));
    }

    private function grouped(Builder $scope, array $f, string $relation, string $label): array
    {
        $m = $this->metrics->forPeriod($f['from'], $f['until'], $scope);
        $rows = $this->people($scope)->filter(fn ($e) => isset($m[$e->id]))->groupBy(fn ($e) => $e->$relation?->name ?? 'Belum ditentukan')->sortKeys()->map(function ($people, $name) use ($m) {
            $x = $people->map(fn ($e) => $m[$e->id]);
            $work = $x->sum('hari_kerja');
            $score = $x->map(fn ($v) => $this->scorer->score($v))->filter(fn ($s) => $s !== null);

            return [$name, $people->count(), $work, $x->sum('hari_hadir'), $x->sum('terlambat'), $x->sum('izin') + $x->sum('sakit') + $x->sum('cuti'), $x->sum('dinas'), $x->sum('alpa'), round($x->sum('jam_kerja'), 1), $work ? round($x->sum('hari_hadir') / $work * 100, 2) : 0, $score->isEmpty() ? '–' : round($score->avg(), 2)];
        });

        return $this->out([$label, 'Pegawai', 'Hari Kerja', 'Hadir', 'Terlambat', 'Izin/Sakit/Cuti', 'Dinas', 'Alpa', 'Jam Kerja', '% Hadir', 'Skor Disiplin'], $rows, range(1, 10));
    }

    private function locations(Builder $scope, array $f): array
    {
        $rows = AttendanceEvent::leftJoin('geofence_polygons as g', 'g.id', '=', 'attendance_events.geofence_polygon_id')->whereIn('attendance_events.employee_id', (clone $scope)->select('employees.id'))->whereBetween('occurred_at', [$f['from'], $f['until']])
            ->when($f['polygon'], fn ($q, $v) => $q->where('g.id', $v))->groupBy('g.id', 'g.name')->orderBy('g.name')
            ->selectRaw("COALESCE(g.name, 'Tanpa area (dinas, jarak jauh, atau entri admin)') as area, COUNT(DISTINCT attendance_events.employee_id) as orang, SUM(type = 'check_in') as masuk, SUM(type = 'check_out') as pulang, SUM(status = 'accepted') as diterima, SUM(status = 'pending') as menunggu, SUM(status = 'rejected') as ditolak, ROUND(AVG(accuracy), 1) as akurasi")->toBase()->get();

        return $this->out(['Area', 'Pegawai', 'Absen Masuk', 'Absen Pulang', 'Diterima', 'Menunggu', 'Ditolak', 'Rata-rata Akurasi (m)'], $rows->map(fn ($r) => array_values((array) $r)), range(1, 7));
    }

    private function records(Builder $scope, array $f, callable $filter, array $extra): array
    {
        $rows = AttendanceRecord::with(['employee' => fn ($q) => $q->withTrashed()->with('unit')])->whereIn('employee_id', (clone $scope)->select('employees.id'))->whereDate('work_date', '>=', $f['from'])->whereDate('work_date', '<=', $f['until'])->tap($filter)->orderBy('work_date')->get();

        return $this->out(['Tanggal', 'Nama', 'NIP', 'Unit', ...array_keys($extra)], $rows->map(fn ($r) => [$r->work_date->translatedFormat('D, d/m/Y'), $r->employee->name, $r->employee->nip ?? $r->employee->employee_number, $r->employee->unit?->name, ...array_map(fn ($x) => $x($r), array_values($extra))]), count($extra) === 3 ? [6] : []);
    }

    private function discipline(Builder $scope, array $f): array
    {
        $m = $this->metrics->forPeriod($f['from'], $f['until'], $scope);
        $rows = $this->people($scope)->filter(fn ($e) => isset($m[$e->id]))->map(fn ($e) => [$e, $m[$e->id], $this->scorer->score($m[$e->id])])->sortByDesc(fn ($x) => $x[2] ?? -1)
            ->map(fn ($x) => [$x[0]->name, $x[0]->nip ?? $x[0]->employee_number, $x[0]->unit?->name, $x[1]['hari_kerja'], $x[1]['terlambat'], $x[1]['menit_terlambat'], $x[1]['pulang_cepat'], $x[1]['alpa'], $x[1]['persen_hadir'], $x[2] ?? '–', DisciplineScorer::grade($x[2])]);

        return $this->out(['Nama', 'NIP', 'Unit', 'Hari Kerja', 'Terlambat', 'Menit Terlambat', 'Pulang Cepat', 'Alpa', '% Hadir', 'Skor', 'Kategori'], $rows, range(3, 9));
    }

    private function requests(Builder $q, Builder $scope, array $f, array $extra = []): array
    {
        $rows = $q->with(['employee.unit'])->whereIn('employee_id', (clone $scope)->select('employees.id'))->whereNot('status', 'draft')->whereDate('start_date', '<=', $f['until'])->whereDate('end_date', '>=', $f['from'])->orderBy('start_date')->get();

        return $this->out(['Nomor', 'Nama', 'Unit', 'Jenis', 'Mulai', 'Selesai', ...array_keys($extra), 'Alasan', 'Status'], $rows->map(fn ($r) => [$r->request_no, $r->employee->name, $r->employee->unit?->name, $r->kindLabel(), $r->start_date->format('d/m/Y'), $r->end_date->format('d/m/Y'), ...array_map(fn ($x) => $x($r), array_values($extra)), $r->reason, $r->statusLabel()]));
    }

    private function overtime(Builder $scope, array $f): array
    {
        $done = AttendanceRecord::whereIn('employee_id', (clone $scope)->select('employees.id'))->whereDate('work_date', '>=', $f['from'])->whereDate('work_date', '<=', $f['until'])->where('overtime_minutes', '>', 0)->get()->keyBy(fn ($r) => $r->employee_id.'|'.$r->work_date->toDateString());

        return $this->requests(OvertimeRequest::query(), $scope, $f, ['Disetujui (mnt)' => fn ($r) => $r->approved_minutes, 'Terlaksana (mnt)' => fn ($r) => $done[$r->employee_id.'|'.$r->start_date->toDateString()]->overtime_minutes ?? 0]);
    }

    private function hours(Builder $scope, array $f): array
    {
        $m = $this->metrics->forPeriod($f['from'], $f['until'], $scope);

        return $this->out(['Nama', 'NIP', 'Unit', 'Hari Hadir', 'Total Jam', 'Rata-rata per Hari', 'Jam Lembur'], $this->people($scope)->filter(fn ($e) => isset($m[$e->id]))->map(fn ($e) => [$e->name, $e->nip ?? $e->employee_number, $e->unit?->name, $m[$e->id]['hari_hadir'], $m[$e->id]['jam_kerja'], round($m[$e->id]['jam_kerja'] / max(1, $m[$e->id]['hari_hadir']), 2), $m[$e->id]['jam_lembur']]), [3, 4, 5, 6]);
    }

    private function anomalies(Builder $scope, array $f): array
    {
        $rows = AnomalyDetection::with(['employee' => fn ($q) => $q->withTrashed(), 'reviewer'])->whereIn('employee_id', (clone $scope)->select('employees.id'))->whereBetween('occurred_at', [$f['from'], $f['until']])->orderBy('occurred_at')->get();

        return $this->out(['ID', 'Waktu', 'Pegawai', 'Jenis', 'Risiko', 'Penjelasan', 'Status', 'Pemeriksa', 'Keputusan'], $rows->map(fn ($a) => [$a->code, $a->occurred_at->format('d/m/Y H.i'), $a->employee->name, $a->typeLabel(), AnomalyDetection::RISKS[$a->risk_level], $a->explanation, AnomalyDetection::STATUSES[$a->status], $a->reviewer?->name, $a->decision]));
    }

    private function audit(array $f): array
    {
        $rows = AuditLog::whereBetween('created_at', [$f['from'], $f['until']])->orderBy('id')->limit(20000)->get();

        return $this->out(['Waktu', 'Pengguna', 'Aktivitas', 'Objek', 'Alasan', 'Alamat IP'], $rows->map(fn ($a) => [$a->created_at->format('d/m/Y H.i.s'), $a->user_name ?? '–', $a->event, $a->auditable_type ? class_basename($a->auditable_type).' #'.$a->auditable_id : ($a->description ?? ''), $a->reason, $a->ip_address]));
    }

    private function remuneration(Builder $scope, array $f): array
    {
        $rows = RemunerationResult::with(['employee' => fn ($q) => $q->withTrashed()->with('unit'), 'period'])->whereIn('employee_id', (clone $scope)->select('employees.id'))
            ->whereHas('period', fn ($q) => $q->where('status', 'approved')->whereBetween('period', [$f['from']->format('Y-m'), $f['until']->format('Y-m')]))->get()->sortBy(fn ($r) => $r->period->period.$r->employee->name);

        return $this->out(['Periode', 'Nama', 'NIP', 'Unit', 'Tunjangan', 'Potongan', 'Diterima'], $rows->map(fn ($r) => [$r->period->period, $r->employee->name, $r->employee->nip ?? $r->employee->employee_number, $r->employee->unit?->name, (float) $r->total_allowance, (float) $r->total_deduction, (float) $r->net]), [4, 5, 6]);
    }
}
