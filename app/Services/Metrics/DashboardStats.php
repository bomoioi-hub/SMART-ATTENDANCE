<?php

namespace App\Services\Metrics;

use App\Enums\DayStatus;
use App\Models\AnomalyDetection;
use App\Models\AttendanceEvent;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Services\Ai\AiClient;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Employee\HierarchyService;
use App\Services\License\LicenseService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Angka dan deret grafik dashboard, seluruhnya dihitung dari database. */
class DashboardStats
{
    public function __construct(private readonly ScheduleResolver $schedules, private readonly AttendanceMetrics $metrics, private readonly DisciplineScorer $scorer) {}

    public function scope(User $user, bool $team = false): Builder
    {
        if ($team) {
            return Employee::query()->active()->whereIn('employees.id', $user->employee ? app(HierarchyService::class)->descendantIds($user->employee->id) : []);
        }

        return Employee::query()->active()->visibleTo($user);
    }

    public function today(User $user, bool $team = false): array
    {
        $scope = $this->scope($user, $team);
        $ids = (clone $scope)->pluck('employees.id');
        $records = AttendanceRecord::whereDate('work_date', today())->whereIn('employee_id', $ids)->get(['employee_id', 'status', 'check_in_at', 'check_out_at', 'overtime_minutes', 'scheduled_out', 'late_minutes']);
        $by = $records->countBy(fn ($r) => $r->status->value);
        $inOffice = $records->whereNotNull('check_in_at');
        $done = $records->pluck('employee_id')->flip();
        // Pegawai terjadwal yang jam masuknya sudah lewat tetapi belum tercatat apa pun.
        $scheduled = $missing = 0;
        foreach (Employee::whereIn('id', $ids)->with(['unit', 'subunit'])->get() as $e) {
            $day = $this->schedules->forDate($e, today());
            if ($day->isWork()) {
                $scheduled++;
                $missing += ! $done->has($e->id) && now()->gt($day->start->copy()->addMinutes($day->rule('late_tolerance_minutes'))) ? 1 : 0;
            }
        }
        $present = $records->filter(fn ($r) => in_array($r->status->value, DayStatus::presentValues(), true) || $r->check_in_at)->count();

        return [
            'total' => $team ? $ids->count() : Employee::visibleTo($user)->count(), 'active' => $ids->count(), 'scheduled' => $scheduled, 'present' => $present,
            'late' => $records->where('late_minutes', '>', 0)->count(), 'absent' => $missing + ($by['alpa'] ?? 0), 'sick' => $by['sakit'] ?? 0, 'permission' => $by['izin'] ?? 0,
            'leave' => $by['cuti'] ?? 0, 'travel' => $by['dinas_luar'] ?? 0, 'overtime' => $records->where('overtime_minutes', '>', 0)->count(),
            'not_out' => $inOffice->whereNull('check_out_at')->count(), 'pending' => $by['menunggu_verifikasi'] ?? 0,
            'arrivals' => $this->arrivals($ids),
            'rate' => $scheduled ? round(min($present, $scheduled) / $scheduled * 100, 1) : null,
        ];
    }

    /** Selisih menit antara absen masuk dan jam masuk masing-masing pegawai hari ini; negatif berarti lebih awal. */
    private function arrivals(Collection $ids): array
    {
        return AttendanceRecord::with('employee:id,name')->whereDate('work_date', today())->whereIn('employee_id', $ids)->whereNotNull('check_in_at')->whereNotNull('scheduled_in')->get(['id', 'employee_id', 'check_in_at', 'scheduled_in', 'late_minutes'])
            ->map(fn ($r) => ['name' => $r->employee->name, 'at' => $r->check_in_at->format('H.i'), 'diff' => (int) floor($r->scheduled_in->diffInMinutes($r->check_in_at, false)), 'late' => $r->late_minutes > 0])->sortBy('diff')->values()->all();
    }

    public function overview(User $user, bool $team = false): array
    {
        $scope = $this->scope($user, $team);
        $month = $this->metrics->forPeriod(today()->startOfMonth(), today(), $scope);
        if ($month->sum('hari_kerja') === 0) { // awal bulan: pakai 30 hari terakhir
            $month = $this->metrics->forPeriod(today()->subDays(30), today(), $scope);
        }
        $scores = $month->map(fn ($m) => $this->scorer->score($m))->filter(fn ($s) => $s !== null);
        $license = app(LicenseService::class);

        return [
            'today' => $this->today($user, $team),
            'discipline' => $scores->isEmpty() ? null : round($scores->avg(), 1),
            'workHours' => round($month->sum('jam_kerja')), 'avgHours' => $month->sum('hari_hadir') ? round($month->sum('jam_kerja') / $month->sum('hari_hadir'), 1) : null,
            'openAnomalies' => AnomalyDetection::whereIn('status', ['open', 'under_review'])->whereIn('employee_id', (clone $scope)->select('employees.id'))->count(),
            'system' => $user->can('system.health') ? ['ai' => app(AiClient::class)->status(), 'license' => $license->status(), 'days_left' => $license->daysLeft()] : null,
            'recent' => AttendanceEvent::with(['employee.unit', 'polygon'])->whereIn('employee_id', (clone $scope)->select('employees.id'))->latest('occurred_at')->limit(8)->get(),
        ];
    }

    public function charts(User $user, bool $team = false): array
    {
        $ids = $this->scope($user, $team)->select('employees.id');
        $base = fn (Carbon $from) => AttendanceRecord::whereIn('employee_id', clone $ids)->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', today());
        $present = "'".implode("','", DayStatus::presentValues())."'";
        $off = "'".implode("','", DayStatus::nonWorkingValues())."'";
        $agg = "SUM(CASE WHEN status IN ($present) THEN 1 ELSE 0 END) as hadir, SUM(CASE WHEN late_minutes > 0 THEN 1 ELSE 0 END) as terlambat, SUM(CASE WHEN status = 'alpa' THEN 1 ELSE 0 END) as alpa, SUM(CASE WHEN status NOT IN ($off) THEN 1 ELSE 0 END) as kerja";

        $daily = $base(today()->subDays(29))->groupBy('work_date')->orderBy('work_date')->selectRaw("work_date, $agg")->toBase()->get();
        // Hari dengan sedikit sekali pegawai terjadwal (misalnya piket akhir pekan) dikeluarkan agar persentasenya tidak menyesatkan.
        $daily = $daily->filter(fn ($r) => $r->kerja > 0 && $r->kerja >= $daily->max('kerja') * .1);
        $period = function (Collection $rows, string $format, string $label) {
            return $rows->groupBy(fn ($r) => Carbon::parse($r->work_date)->format($format))->map(fn ($g) => ['label' => Carbon::parse($g->first()->work_date)->translatedFormat($label), 'rate' => round($g->sum('hadir') / max(1, $g->sum('kerja')) * 100, 1), 'late' => (int) $g->sum('terlambat'), 'absent' => (int) $g->sum('alpa')])->values();
        };
        $yearRows = $base(today()->startOfYear()->subYears(2))->groupBy('work_date')->orderBy('work_date')->selectRaw("work_date, $agg")->toBase()->get()->filter(fn ($r) => $r->kerja > 0);
        $row = fn ($r) => ['date' => substr((string) $r->work_date, 0, 10), 'label' => Carbon::parse($r->work_date)->translatedFormat('j M'), 'rate' => round($r->hadir / max(1, $r->kerja) * 100, 1), 'late' => (int) $r->terlambat, 'absent' => (int) $r->alpa];

        return [
            'trend' => [
                'daily' => $daily->map($row)->values(),
                'weekly' => $period($yearRows->filter(fn ($r) => $r->work_date >= today()->subWeeks(12)->toDateString()), 'o-W', '\M\g j M'),
                'monthly' => $period($yearRows->filter(fn ($r) => $r->work_date >= today()->subMonths(11)->startOfMonth()->toDateString()), 'Y-m', 'M Y'),
                'yearly' => $period($yearRows, 'Y', 'Y'),
            ],
            'units' => AttendanceRecord::join('employees', 'employees.id', '=', 'attendance_records.employee_id')->join('organizational_units as u', 'u.id', '=', 'employees.unit_id')
                ->whereIn('employees.id', clone $ids)->whereDate('work_date', '>=', today()->subDays(29))
                ->groupBy('u.id', 'u.name')->selectRaw('u.name, '.str_replace(['status', 'late_minutes'], ['attendance_records.status', 'attendance_records.late_minutes'], $agg).', AVG(NULLIF(work_minutes,0)) as menit')->toBase()->get()
                ->filter(fn ($r) => $r->kerja > 0)->map(fn ($r) => ['name' => $r->name, 'rate' => round($r->hadir / $r->kerja * 100, 1), 'late_rate' => round($r->terlambat / $r->kerja * 100, 1), 'hours' => round($r->menit / 60, 1)])->sortByDesc('rate')->values(),
            'status' => $base(today()->subDays(29))->whereNotIn('status', DayStatus::nonWorkingValues())->groupBy('status')->selectRaw('status, count(*) as n')->toBase()->pluck('n', 'status')
                ->map(fn ($n, $s) => ['label' => DayStatus::from($s)->label(), 'n' => (int) $n])->sortByDesc('n')->values(),
            'anomalies' => AnomalyDetection::whereIn('employee_id', clone $ids)->where('occurred_at', '>=', today()->subDays(29))->groupBy('type')->selectRaw('type, count(*) as n')->pluck('n', 'type')
                ->map(fn ($n, $t) => ['label' => AnomalyDetection::TYPES[$t] ?? $t, 'n' => (int) $n])->sortByDesc('n')->values(),
            'heatmap' => $this->heatmap(clone $ids),
        ];
    }

    /** Jumlah absen masuk per jam dan hari dalam 30 hari terakhir. */
    private function heatmap($ids): array
    {
        $grid = [];
        foreach (AttendanceRecord::whereIn('employee_id', $ids)->whereDate('work_date', '>=', today()->subDays(29))->whereNotNull('check_in_at')->toBase()->pluck('check_in_at') as $at) {
            $t = Carbon::parse($at);
            $grid[$t->dayOfWeekIso][$t->hour] = ($grid[$t->dayOfWeekIso][$t->hour] ?? 0) + 1;
        }
        $hours = collect($grid)->flatMap(fn ($h) => array_keys($h));

        return ['grid' => $grid, 'from' => $hours->min() ?? 6, 'to' => $hours->max() ?? 18, 'max' => collect($grid)->flatten()->max() ?? 0];
    }
}
