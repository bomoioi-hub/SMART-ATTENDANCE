<?php

namespace App\Console\Commands;

use App\Services\System\EnvFile;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class Prepare extends Command
{
    protected $signature = 'attendance:prepare';

    protected $description = 'Menyiapkan .env dan seluruh kunci rahasia (aman dijalankan berulang)';

    public function handle(): int
    {
        $env = base_path('.env');
        if (! File::exists($env)) {
            File::copy(base_path('.env.example'), $env);
            $this->info('.env dibuat dari .env.example');
        }
        $get = fn (string $key, ?string $file = null) => preg_match('/^'.$key.'=(.*)$/m', File::get($file ?? $env), $m) ? trim($m[1], " \t\r'\"") : '';
        $new = [];
        foreach (['APP_KEY', 'BIOMETRIC_KEY'] as $key) {
            if ($get($key) === '') {
                $new[$key] = 'base64:'.base64_encode(random_bytes(32));
            }
        }
        if ($get('AI_SERVICE_SECRET') === '') {
            $new['AI_SERVICE_SECRET'] = Str::random(64);
        }
        // Konfigurasi distribusi resmi (hash lisensi) ditempatkan di luar repository oleh pemilik aplikasi.
        $dist = base_path('deployment/distribution.env');
        if (File::exists($dist)) {
            foreach (['LICENSE_KEY_HASH', 'LICENSE_PUBLIC_KEY', 'LICENSE_SERVER_URL'] as $key) {
                if ($get($key) === '' && $get($key, $dist) !== '') {
                    $new[$key] = $get($key, $dist);
                }
            }
        }
        EnvFile::write($new, $env);
        $ai = base_path('ai-service/.env');
        if (! File::exists($ai)) {
            File::copy(base_path('ai-service/.env.example'), $ai);
        }
        EnvFile::write(['AI_SERVICE_SECRET' => $new['AI_SERVICE_SECRET'] ?? $get('AI_SERVICE_SECRET')], $ai);
        $this->info($new ? 'Kunci dibuat: '.implode(', ', array_keys($new)) : 'Semua kunci sudah ada, tidak ada yang diubah.');

        return self::SUCCESS;
    }
}
