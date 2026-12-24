<?php

namespace App\Services\Attendance;

use Carbon\Carbon;
use Carbon\CarbonInterface;

/** Jadwal satu pegawai pada satu tanggal, sudah diterjemahkan ke waktu mutlak. */
class DaySchedule
{
    public function __construct(
        public readonly Carbon $date,
        public readonly string $kind, // work|holiday|off|none
        public readonly string $name,
        public readonly ?Carbon $start = null,
        public readonly ?Carbon $end = null,
        public readonly array $rules = [],
        public readonly ?int $scheduleId = null,
        public readonly ?int $shiftId = null,
    ) {}

    public function isWork(): bool
    {
        return $this->kind === 'work';
    }

    public function rule(string $key): int
    {
        return (int) ($this->rules[$key] ?? 0);
    }

    public function checkInOpens(): Carbon
    {
        return $this->start->copy()->subMinutes($this->rule('checkin_open_minutes'));
    }

    public function checkInCloses(): Carbon
    {
        return $this->start->copy()->addMinutes($this->rule('checkin_close_minutes') + $this->rule('flex_minutes'));
    }

    public function checkOutCloses(): Carbon
    {
        return $this->end->copy()->addMinutes($this->rule('checkout_close_minutes') + $this->rule('flex_minutes'));
    }

    public function isClosedAt(CarbonInterface $now): bool
    {
        return $this->isWork() ? $now->gt($this->checkOutCloses()) : $now->gt($this->date->copy()->endOfDay());
    }

    public function hours(): string
    {
        return $this->isWork() ? $this->start->format('H.i').'–'.$this->end->format('H.i') : '';
    }
}
