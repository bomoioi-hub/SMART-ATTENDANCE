<?php

namespace App\Services\System;

use App\Models\InstallationSetting;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PDO;
use Throwable;

class Installer
{
    public static function isInstalled(): bool
    {
        return config('attendance.installed') ?? is_file(config('attendance.install_lock'));
    }

    /** @return list<array{label:string,ok:bool,required:bool,detail:string}> */
    public function requirements(): array
    {
        $rows = [['label' => 'PHP 8.3 atau lebih baru', 'ok' => PHP_VERSION_ID >= 80300, 'required' => true, 'detail' => PHP_VERSION]];
        foreach (['pdo_mysql' => true, 'mbstring' => true, 'openssl' => true, 'curl' => true, 'fileinfo' => true, 'dom' => true, 'zip' => true, 'gd' => true, 'intl' => false, 'sodium' => false] as $ext => $required) {
            $ok = extension_loaded($ext);
            $rows[] = ['label' => "Ekstensi $ext", 'ok' => $ok, 'required' => $required, 'detail' => $ok ? 'aktif' : "aktifkan extension=$ext di php.ini lalu mulai ulang Apache"];
        }
        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $ok = is_writable(base_path($dir));
            $rows[] = ['label' => "Folder $dir dapat ditulisi", 'ok' => $ok, 'required' => true, 'detail' => $ok ? 'ya' : 'beri izin tulis pada folder ini'];
        }
        $ok = is_writable(base_path('.env'));
        $rows[] = ['label' => 'Berkas .env dapat ditulisi', 'ok' => $ok, 'required' => true, 'detail' => $ok ? 'ya' : 'jalankan scripts\\windows\\install.bat atau php artisan attendance:prepare'];

        return $rows;
    }

    public function requirementsPass(): bool
    {
        return collect($this->requirements())->every(fn ($r) => $r['ok'] || ! $r['required']);
    }

    /** Menguji koneksi, membuat database bila belum ada, lalu menyimpan ke .env. Mengembalikan pesan galat atau null. */
    public function configureDatabase(array $db): ?string
    {
        try {
            $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $db['username'], $db['password'] ?? '', [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5]);
            try {
                $pdo->exec("USE `{$db['database']}`"); // hosting bersama biasanya tidak memberi hak CREATE DATABASE
            } catch (Throwable) {
                $pdo->exec("CREATE DATABASE `{$db['database']}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
                $pdo->exec("USE `{$db['database']}`");
            }
        } catch (Throwable $e) {
            return 'Koneksi gagal: '.$e->getMessage();
        }
        EnvFile::write(['DB_CONNECTION' => 'mysql', 'DB_HOST' => $db['host'], 'DB_PORT' => $db['port'], 'DB_DATABASE' => $db['database'], 'DB_USERNAME' => $db['username'], 'DB_PASSWORD' => $db['password'] ?? '']);

        return null;
    }

    public function databaseReady(): bool
    {
        try {
            DB::connection()->getPdo();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public function migrated(): bool
    {
        try {
            return DB::getSchemaBuilder()->hasTable('licenses') && DB::table('roles')->where('name', 'super-admin')->exists();
        } catch (Throwable) {
            return false;
        }
    }

    public function migrate(): void
    {
        @set_time_limit(300);
        Artisan::call('migrate', ['--force' => true]);
        Artisan::call('db:seed', ['--class' => ReferenceSeeder::class, '--force' => true]);
    }

    public function finish(): void
    {
        InstallationSetting::updateOrCreate(['key' => 'version'], ['value' => config('attendance.version')]);
        InstallationSetting::firstOrCreate(['key' => 'installed_at'], ['value' => now()->toDateTimeString()]);
        File::put(config('attendance.install_lock'), now()->toIso8601String());
    }
}
