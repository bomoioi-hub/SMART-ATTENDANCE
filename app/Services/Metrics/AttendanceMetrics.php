<?php

namespace App\Services\Metrics;

use App\Enums\DayStatus;
use App\Models\AttendanceRecord;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Rekap kehadiran per pegawai pada suatu periode; dasar laporan, skor kedisiplinan, dan remunerasi. */
class AttendanceMetrics
{
    /** Nama variabel yang tersedia di rumus beserta artinya. */
    public const VARIABLES = [
        'hari_kerja' => 'Jumlah hari kerja terjadwal',
        'hari_hadir' => 'Jumlah hari hadir (termasuk dinas luar dan WFH/WFA bila diatur)',
        'terlambat' => 'Jumlah hari terlambat',
        'menit_terlambat' => 'Total menit keterlambatan',
        'pulang_cepat' => 'Jumlah hari pulang cepat',
        'menit_pulang_cepat' => 'Total menit pulang cepat',
        'izin' => 'Jumlah hari izin',
        'sakit' => 'Jumlah hari sakit',
        'cuti' => 'Jumlah hari cuti',
        'dinas' => 'Jumlah hari dinas luar',
        'alpa' => 'Jumlah hari alpa',
        'tidak_lengkap' => 'Jumlah hari dengan absen masuk atau pulang yang hilang',
        'jam_kerja' => 'Total jam kerja efektif',
        'lembur' => 'Jumlah hari lembur',
        'jam_lembur' => 'Total jam lembur disetujui',
        'persen_hadir' => 'Persentase kehadiran: hari_hadir / hari_kerja x 100',
        'persen_sah' => 'Persentase kehadiran ditambah ketidakhadiran yang sah',
    ];

    /** @return Collection<int,array> kunci = employee_id */
    public function forPeriod(CarbonInterface $from, CarbonInterface $to, ?Builder $employees = null): Collection
    {
        $remote = setting('attendance.count_wfh_present');
        $present = array_values(array_diff(DayStatus::presentValues(), $remote ? [] : ['wfh', 'wfa']));
        $in = fn (array $v) => "'".implode("','", $v)."'";
        $count = fn (string $cond) => "SUM(CASE WHEN $cond THEN 1 ELSE 0 END)";

        $rows = AttendanceRecord::query()
            ->whereDate('work_date', '>=', $from->toDateString())->whereDate('work_date', '<=', $to->toDateString())
            ->when($employees, fn ($q) => $q->whereIn('employee_id', (clone $employees)->select('employees.id')))
            ->groupBy('employee_id')
            ->selectRaw('employee_id')
            ->selectRaw($count('status NOT IN ('.$in(DayStatus::nonWorkingValues()).')').' as hari_kerja')
            ->selectRaw($count('status IN ('.$in($present).')').' as hari_hadir')
            ->selectRaw($count('late_minutes > 0').' as terlambat')
            ->selectRaw('SUM(late_minutes) as menit_terlambat')
            ->selectRaw($count('early_minutes > 0').' as pulang_cepat')
            ->selectRaw('SUM(early_minutes) as menit_pulang_cepat')
            ->selectRaw($count("status = 'izin'").' as izin')
            ->selectRaw($count("status = 'sakit'").' as sakit')
            ->selectRaw($count("status = 'cuti'").' as cuti')
            ->selectRaw($count("status = 'dinas_luar'").' as dinas')
            ->selectRaw($count("status = 'alpa'").' as alpa')
            ->selectRaw($count("status IN ('tidak_absen_masuk','tidak_absen_pulang')").' as tidak_lengkap')
            ->selectRaw('SUM(work_minutes) as menit_kerja')
            ->selectRaw($count('overtime_minutes > 0').' as lembur')
            ->selectRaw('SUM(overtime_minutes) as menit_lembur')
            ->toBase()->get();

        return $rows->mapWithKeys(function ($r) {
            $m = array_map('intval', (array) $r);
            $days = max(0, $m['hari_kerja']);

            return [$m['employee_id'] => [
                ...array_diff_key($m, ['employee_id' => 1, 'menit_kerja' => 1, 'menit_lembur' => 1]),
                'jam_kerja' => round($m['menit_kerja'] / 60, 2),
                'jam_lembur' => round($m['menit_lembur'] / 60, 2),
                'persen_hadir' => $days ? round($m['hari_hadir'] / $days * 100, 2) : 0.0,
                'persen_sah' => $days ? round(min($days, $m['hari_hadir'] + $m['izin'] + $m['sakit'] + $m['cuti']) / $days * 100, 2) : 0.0,
            ]];
        });
    }

    public static function empty(): array
    {
        return array_map(fn () => 0, self::VARIABLES);
    }
}
