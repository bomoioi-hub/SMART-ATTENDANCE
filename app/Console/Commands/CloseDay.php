<?php

namespace App\Console\Commands;

use App\Services\Ai\AnalyticsService;
use App\Services\Attendance\AttendanceEngine;
use Carbon\Carbon;
use Illuminate\Console\Command;

class CloseDay extends Command
{
    protected $signature = 'attendance:close {date? : YYYY-MM-DD, bawaan kemarin dan hari ini}';

    protected $description = 'Menghitung status akhir harian seluruh pegawai';

    public function handle(AttendanceEngine $engine, AnalyticsService $analytics): int
    {
        foreach ($this->argument('date') ? [Carbon::parse($this->argument('date'))] : [today()->subDay(), today()] as $date) {
            $this->line($date->toDateString().': '.$engine->closeDay($date).' rekaman');
        }
        $this->line('Prediksi dicocokkan dengan kenyataan: '.$analytics->reconcile());

        return self::SUCCESS;
    }
}
