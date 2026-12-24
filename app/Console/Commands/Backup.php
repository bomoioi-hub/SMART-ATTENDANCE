<?php

namespace App\Console\Commands;

use App\Services\System\BackupService;
use Illuminate\Console\Command;

class Backup extends Command
{
    protected $signature = 'attendance:backup';

    protected $description = 'Membuat backup database terjadwal';

    public function handle(BackupService $service): int
    {
        $b = $service->create('scheduled');
        $this->info("{$b->filename} ({$b->size} byte)");

        return self::SUCCESS;
    }
}
