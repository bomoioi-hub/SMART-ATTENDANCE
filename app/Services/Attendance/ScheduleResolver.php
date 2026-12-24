<?php

namespace App\Services\Attendance;

use App\Models\Employee;
use App\Models\EmployeeShift;
use App\Models\HolidayCalendar;
use App\Models\ShiftTemplate;
use App\Models\WorkSchedule;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Menentukan jadwal kerja pegawai pada suatu tanggal.
 *
 * Urutan: (1) penugasan shift pada tanggal itu; (2) hari libur; (3) jadwal dengan prioritas tertinggi di antara jadwal
 * pegawai, jadwal unit, dan jadwal umum. Pada prioritas yang sama, yang paling spesifik menang. Jadwal Ramadan cukup
 * diberi masa berlaku dan prioritas lebih tinggi.
 */
class ScheduleResolver
{
    private const RULES = ['checkin_open_minutes', 'checkin_close_minutes', 'checkout_close_minutes', 'late_tolerance_minutes', 'early_leave_tolerance_minutes', 'break_minutes', 'effective_minutes', 'overtime_after_minutes', 'flex_minutes'];

    private ?Collection $schedules = null;

    private array $holidays = [];

    private array $units = [];

    public function forDate(Employee $employee, CarbonInterface $date): DaySchedule
    {
        $day = Carbon::parse($date->toDateString());
        $shift = EmployeeShift::with('shift')->where('employee_id', $employee->id)->whereDate('date', $day)->first();
        if ($shift) {
            return $shift->is_off || ! $shift->shift
                ? new DaySchedule($day, 'off', 'Libur shift')
                : $this->build($day, $shift->shift, 'Shift '.$shift->shift->name, shiftId: $shift->shift->id);
        }

        $units = $this->unitIds($employee);
        $holiday = $this->holidaysOn($day)->first(fn ($h) => $h->unit_id === null || in_array($h->unit_id, $units, true));
        if ($holiday) {
            return new DaySchedule($day, 'holiday', $holiday->name);
        }

        $schedule = $this->activeSchedules()
            ->filter(fn ($s) => (! $s->valid_from || $day->gte($s->valid_from)) && (! $s->valid_until || $day->lte($s->valid_until)))
            ->map(function ($s) use ($employee, $units) {
                $rank = match (true) {
                    $s->id === $employee->work_schedule_id => 3,
                    $s->unit_id !== null && in_array($s->unit_id, $units, true) => 2,
                    $s->unit_id === null && ($s->is_default || $s->priority > 0) => 1,
                    default => 0,
                };

                return ['s' => $s, 'rank' => $rank];
            })
            ->where('rank', '>', 0)
            ->sortByDesc(fn ($x) => [$x['s']->priority, $x['rank'], $x['s']->is_default])
            ->first()['s'] ?? null;

        if (! $schedule) {
            return new DaySchedule($day, 'none', 'Belum ada jadwal');
        }
        if (! in_array($day->dayOfWeekIso, array_map('intval', $schedule->work_days ?? []), true)) {
            return new DaySchedule($day, 'off', 'Bukan hari kerja', scheduleId: $schedule->id);
        }

        return $this->build($day, $schedule, $schedule->name, $schedule->day_overrides[$day->dayOfWeekIso] ?? [], scheduleId: $schedule->id);
    }

    /** Jumlah hari kerja terjadwal pada rentang tanggal (dipakai untuk menghitung lama cuti). */
    public function countWorkingDays(Employee $employee, CarbonInterface $from, CarbonInterface $to): int
    {
        $n = 0;
        for ($d = Carbon::parse($from->toDateString()); $d->lte($to); $d->addDay()) {
            $n += $this->forDate($employee, $d)->isWork() ? 1 : 0;
        }

        return $n;
    }

    public function flush(): void
    {
        $this->schedules = null;
        $this->holidays = $this->units = [];
    }

    private function build(Carbon $day, WorkSchedule|ShiftTemplate $t, string $name, array $override = [], ?int $scheduleId = null, ?int $shiftId = null): DaySchedule
    {
        $start = $day->copy()->setTimeFromTimeString($override['start_time'] ?? $t->start_time);
        $end = $day->copy()->setTimeFromTimeString($override['end_time'] ?? $t->end_time);
        if ($t->crosses_midnight || $end->lte($start)) {
            $end->addDay();
        }
        $rules = collect(self::RULES)->mapWithKeys(fn ($k) => [$k => (int) ($override[$k] ?? $t->$k)])->all();

        return new DaySchedule($day, 'work', $name, $start, $end, $rules, $scheduleId, $shiftId);
    }

    private function activeSchedules(): Collection
    {
        return $this->schedules ??= WorkSchedule::where('is_active', true)->get();
    }

    private function holidaysOn(Carbon $day): Collection
    {
        return $this->holidays[$day->toDateString()] ??= HolidayCalendar::whereDate('date', $day)->get();
    }

    private function unitIds(Employee $e): array
    {
        return $this->units[$e->unit_id.'-'.$e->subunit_id] ??= array_values(array_unique([...($e->unit?->ancestorIds() ?? []), ...($e->subunit?->ancestorIds() ?? [])]));
    }
}
