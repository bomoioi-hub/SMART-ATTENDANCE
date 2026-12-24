<?php

use App\Services\System\Installer;
use Illuminate\Support\Facades\Schedule;

// Windows: jalankan scripts\windows\install-scheduler.bat agar `php artisan schedule:run` dipanggil setiap menit.
if (Installer::isInstalled()) {
    Schedule::command('attendance:remind')->everyMinute()->withoutOverlapping(10);
    Schedule::command('attendance:close')->hourlyAt(5)->withoutOverlapping(30);
    Schedule::command('attendance:backup')->dailyAt('01:30');
    Schedule::command('attendance:purge')->dailyAt('02:30');
}
