<?php

namespace App\Services\Ai;

use App\Models\AiModel;
use App\Models\AiPrediction;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceRecord;
use App\Models\AttendanceVerification;
use App\Models\Employee;
use App\Services\Attendance\RiskEngine;
use App\Services\Attendance\ScheduleResolver;
use App\Services\Metrics\AttendanceMetrics;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/** Menyiapkan fitur dari data absensi nyata, melatih model di AI service, dan menyimpan versi serta prediksinya. */
class AnalyticsService
{
    private const WORKED = ['hadir', 'terlambat', 'tidak_absen_pulang'];

    public function __construct(
        private readonly AiClient $ai,
        private readonly ScheduleResolver $schedules,
        private readonly AttendanceMetrics $metrics,
        private readonly RiskEngine $risk,
    ) {}

    public function train(): AiModel
    {
        $rows = $this->trainingRows();
        $r = $this->ai->request('POST', '/v1/analytics/late/train', [
            'rows' => $rows, 'min_samples' => setting('ai.min_training_samples'), 'min_days' => setting('ai.min_training_days'),
        ], 180);
        if ($r['beats_baseline']) {
            AiModel::where('purpose', 'late_prediction')->update(['is_active' => false]);
        }

        return AiModel::create([
            'name' => 'Prediksi keterlambatan', 'purpose' => 'late_prediction', 'algorithm' => $r['algorithm'], 'version' => $r['version'],
            'samples' => $r['samples'], 'metrics' => $r['metrics'] + ['test_samples' => $r['test_samples'], 'days' => $r['days']],
            'baseline_metrics' => $r['baseline_metrics'], 'feature_importance' => $r['feature_importance'],
            'beats_baseline' => $r['beats_baseline'], 'is_active' => $r['beats_baseline'], 'trained_at' => now(), 'created_by' => Auth::id(),
        ]);
    }

    public function activeModel(): ?AiModel
    {
        return AiModel::where('purpose', 'late_prediction')->where('is_active', true)->latest('id')->first();
    }

    /** Prediksi untuk satu tanggal; hanya pegawai yang terjadwal dan riwayatnya cukup. */
    public function predict(CarbonInterface $date): int
    {
        $model = $this->activeModel() ?? throw new AiException('no_model', 'Belum ada model aktif. Latih model lebih dulu; model hanya aktif bila lebih baik daripada baseline.', 422);
        $history = $this->history($date->copy()->subDays(45), $date->copy()->subDay());
        $unitRates = $this->unitRates($history);
        $rows = [];
        foreach (Employee::active()->with(['unit', 'subunit'])->get() as $e) {
            $day = $this->schedules->forDate($e, $date);
            $past = $history->get($e->id, collect());
            if ($day->isWork() && $past->count() >= 10) {
                $rows[] = ['employee_id' => $e->id] + $this->features($past, $date, $day->start, $unitRates[$e->unit_id] ?? 0);
            }
        }
        if (! $rows) {
            throw new AiException('insufficient_data', 'Tidak ada pegawai terjadwal dengan riwayat minimal 10 hari kerja untuk tanggal ini.', 422);
        }
        $r = $this->ai->request('POST', '/v1/analytics/late/predict', ['version' => $model->version, 'rows' => $rows], 60);
        foreach ($r['predictions'] as $p) {
            AiPrediction::updateOrCreate(
                ['ai_model_id' => $model->id, 'employee_id' => $p['employee_id'], 'target_date' => $date->toDateString()],
                ['probability' => $p['probability'], 'confidence' => $p['confidence'], 'explanation' => $p['explanation']],
            );
        }

        return count($r['predictions']);
    }

    /** Mengisi hasil nyata untuk prediksi yang harinya sudah lewat, sebagai bahan pemantauan model. */
    public function reconcile(): int
    {
        $n = 0;
        foreach (AiPrediction::whereNull('actual')->whereDate('target_date', '<', today())->get() as $p) {
            $rec = AttendanceRecord::where('employee_id', $p->employee_id)->whereDate('work_date', $p->target_date)->first();
            if ($rec?->check_in_at) {
                $p->update(['actual' => $rec->late_minutes > 0]);
                $n++;
            }
        }

        return $n;
    }

    /** Kinerja model pada data sesungguhnya setelah dipakai. */
    public function monitoring(AiModel $model): ?array
    {
        $rows = AiPrediction::where('ai_model_id', $model->id)->whereNotNull('actual')->get(['probability', 'actual']);
        if ($rows->count() < 30) {
            return null;
        }

        return [
            'n' => $rows->count(),
            'brier' => round($rows->avg(fn ($r) => ($r->probability - (int) $r->actual) ** 2), 4),
            'predicted_rate' => round($rows->avg('probability') * 100, 1),
            'actual_rate' => round($rows->avg(fn ($r) => (int) $r->actual) * 100, 1),
        ];
    }

    public function detectAnomalies(int $days = 30): int
    {
        $rows = $this->profiles($days);
        $r = $this->ai->request('POST', '/v1/analytics/anomalies', ['rows' => $rows], 60);
        $n = 0;
        foreach ($r['anomalies'] as $a) {
            $why = collect($a['reasons'])->map(fn ($x) => $x['feature'].' '.$this->decimal($x['value']).' (umumnya '.$this->decimal($x['typical']).')')->implode('; ');
            $n += $this->risk->flag(Employee::find($a['employee_id']), 'pattern', $a['risk'], "Pola $days hari terakhir berbeda dari kebanyakan pegawai: $why.", ['score' => $a['score'], 'reasons' => $a['reasons'], 'algorithm' => 'Isolation Forest'], 'ml') ? 1 : 0;
        }

        return $n;
    }

    public function clusters(int $days = 60): array
    {
        return $this->ai->request('POST', '/v1/analytics/clusters', ['rows' => $this->profiles($days)], 60);
    }

    private function profiles(int $days): array
    {
        $from = today()->subDays($days);
        $m = $this->metrics->forPeriod($from, today());
        $in = AttendanceRecord::whereDate('work_date', '>=', $from)->whereNotNull('check_in_at')->whereNotNull('scheduled_in')->get(['employee_id', 'check_in_at', 'scheduled_in'])
            ->groupBy('employee_id')->map(function ($rows) {
                $v = $rows->map(fn ($r) => $r->scheduled_in->diffInMinutes($r->check_in_at, false));
                $avg = $v->avg();

                return sqrt($v->avg(fn ($x) => ($x - $avg) ** 2));
            });
        $fix = AttendanceCorrection::where('submitted_at', '>=', $from)->groupBy('employee_id')->selectRaw('employee_id, count(*) n')->pluck('n', 'employee_id');
        $fail = AttendanceVerification::where('result', 'rejected')->where('created_at', '>=', $from)->groupBy('employee_id')->selectRaw('employee_id, count(*) n')->pluck('n', 'employee_id');

        return $m->filter(fn ($x) => $x['hari_kerja'] >= 5)->map(fn ($x, $id) => [
            'employee_id' => $id,
            'late_rate' => round($x['terlambat'] / $x['hari_kerja'], 4), 'absent_rate' => round($x['alpa'] / $x['hari_kerja'], 4), 'early_rate' => round($x['pulang_cepat'] / $x['hari_kerja'], 4),
            'avg_late_minutes' => round($x['menit_terlambat'] / max(1, $x['terlambat']), 1), 'avg_work_minutes' => round($x['jam_kerja'] * 60 / max(1, $x['hari_hadir']), 1),
            'std_in_minutes' => round($in[$id] ?? 0, 2), 'correction_count' => (int) ($fix[$id] ?? 0), 'failed_verifications' => (int) ($fail[$id] ?? 0),
        ])->values()->all();
    }

    private function trainingRows(): array
    {
        $history = $this->history(today()->subDays(365), today()->subDay());
        $rows = [];
        // Rasio unit dihitung dari seluruh rentang per bulan agar tidak membocorkan hari yang diprediksi.
        $monthly = [];
        foreach ($history->flatten(1) as $r) {
            $monthly[$r->unit_id][$r->work_date->format('Y-m')][] = $r->late_minutes > 0 ? 1 : 0;
        }
        foreach ($history as $records) {
            $records = $records->values();
            for ($i = 10; $i < $records->count(); $i++) {
                $r = $records[$i];
                $prevMonth = $monthly[$r->unit_id][$r->work_date->copy()->startOfMonth()->subDay()->format('Y-m')] ?? [];
                $rows[] = ['date' => $r->work_date->toDateString(), 'late' => $r->late_minutes > 0 ? 1 : 0]
                    + $this->features($records->slice(max(0, $i - 30), min(30, $i)), $r->work_date, $r->scheduled_in, $prevMonth ? array_sum($prevMonth) / count($prevMonth) : 0);
            }
        }

        return $rows;
    }

    private function features(Collection $past, CarbonInterface $date, CarbonInterface $start, float $unitRate): array
    {
        $late = $past->map(fn ($r) => $r->late_minutes > 0 ? 1 : 0);
        $last = $past->last();
        $lastLate = $past->last(fn ($r) => $r->late_minutes > 0);

        return [
            'late_rate_30' => round($late->avg() ?? 0, 4),
            'late_rate_7' => round($late->slice(-7)->avg() ?? 0, 4),
            'avg_late_minutes' => round($past->avg('late_minutes') ?? 0, 2),
            'days_since_late' => $lastLate ? min(60, (int) $lastLate->work_date->diffInDays($date)) : 60,
            'weekday' => $date->dayOfWeekIso,
            'is_monday' => $date->dayOfWeekIso === 1 ? 1 : 0,
            'after_holiday' => $last && $last->work_date->diffInDays($date) > ($date->dayOfWeekIso === 1 ? 3 : 1) ? 1 : 0,
            'start_minute' => $start->hour * 60 + $start->minute,
            'prev_work_minutes' => (int) $last?->work_minutes,
            'prev_overtime' => $last?->overtime_minutes > 0 ? 1 : 0,
            'unit_late_rate' => round($unitRate, 4),
        ];
    }

    private function history(CarbonInterface $from, CarbonInterface $to): Collection
    {
        return AttendanceRecord::join('employees', 'employees.id', '=', 'attendance_records.employee_id')
            ->whereDate('work_date', '>=', $from)->whereDate('work_date', '<=', $to)
            ->whereIn('attendance_records.status', self::WORKED)->whereNotNull('check_in_at')->whereNotNull('scheduled_in')->orderBy('work_date')
            ->get(['attendance_records.employee_id', 'work_date', 'late_minutes', 'work_minutes', 'overtime_minutes', 'scheduled_in', 'employees.unit_id'])->groupBy('employee_id');
    }

    private function unitRates(Collection $history): array
    {
        return $history->flatten(1)->groupBy('unit_id')->map(fn ($r) => $r->avg(fn ($x) => $x->late_minutes > 0 ? 1 : 0))->all();
    }

    /** Ringkasan kecukupan data, ditampilkan sebelum pelatihan. */
    public function readiness(): array
    {
        $q = AttendanceRecord::whereIn('status', self::WORKED)->whereNotNull('check_in_at')->whereDate('work_date', '<', today());

        return ['samples' => (clone $q)->count(), 'days' => (clone $q)->distinct()->count('work_date'), 'need_samples' => setting('ai.min_training_samples'), 'need_days' => setting('ai.min_training_days')];
    }

    public static function parseDate(?string $d): Carbon
    {
        return $d ? Carbon::parse($d) : today()->addDay();
    }

    /** Angka untuk dibaca orang: koma desimal, paling banyak dua angka di belakangnya. */
    private function decimal(mixed $n): string
    {
        return is_numeric($n) ? rtrim(rtrim(number_format((float) $n, 2, ',', '.'), '0'), ',') : (string) $n;
    }
}
