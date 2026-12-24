<?php

namespace App\Console\Commands;

use App\Services\License\LicenseService;
use App\Services\System\Installer;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

class Demo extends Command
{
    protected $signature = 'attendance:demo {--fresh : Hapus SELURUH data lalu isi data demo} {--days=30 : Panjang riwayat absensi simulasi}';

    protected $description = 'Memasang aplikasi dengan data demo sintetis. Jangan dijalankan di production';

    public function handle(Installer $installer, LicenseService $license): int
    {
        if (app()->isProduction() && Installer::isInstalled() && ! $this->option('fresh')) {
            $this->error('Aplikasi sudah terpasang. Data demo hanya untuk instalasi baru atau dengan opsi --fresh.');

            return self::FAILURE;
        }
        if ($this->option('fresh')) {
            if (! $this->confirm('Seluruh data di database '.config('database.connections.mysql.database').' akan DIHAPUS. Lanjutkan?', ! $this->input->isInteractive())) {
                return self::FAILURE;
            }
            $this->call('db:wipe', ['--force' => true]);
        }
        DemoSeeder::$days = max(7, min(365, (int) $this->option('days')));
        $installer->migrate();
        $license->initialize();
        $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        $installer->finish();
        $this->info('Data demo siap. Semua akun memakai kata sandi: '.DemoSeeder::PASSWORD);
        $this->table(['Peran', 'Username'], [['Super Admin', 'superadmin'], ['Admin Kepegawaian', 'admin1'], ['Pimpinan', 'pimpinan01'], ['Pegawai', 'pegawai001'], ['Auditor', 'auditor']]);

        return self::SUCCESS;
    }
}
