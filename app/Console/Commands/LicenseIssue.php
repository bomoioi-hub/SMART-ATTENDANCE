<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class LicenseIssue extends Command
{
    protected $signature = 'license:issue {licensee : Nama penerima lisensi} {--host= : Ikat ke nama host} {--activate-before= : Batas tanggal aktivasi} {--key-file= : Berkas kunci privat (dibuat bila belum ada)}';

    protected $description = 'Khusus pemilik aplikasi: menerbitkan token lisensi bertanda tangan Ed25519';

    public function handle(): int
    {
        $file = $this->option('key-file') ?: storage_path('app/private/license-signing.key');
        if (! File::exists($file)) {
            File::ensureDirectoryExists(dirname($file));
            File::put($file, base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())));
            @chmod($file, 0600);
            $this->warn("Kunci privat baru dibuat di $file. Pindahkan ke tempat aman dan jangan pernah didistribusikan.");
        }
        $secret = base64_decode(trim(File::get($file)));
        $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $payload = $b64(json_encode(array_filter([
            'product' => 'smart-attendance-ai', 'licensee' => $this->argument('licensee'), 'host' => $this->option('host'),
            'activate_before' => $this->option('activate-before'), 'issued_at' => now()->toDateString(), 'id' => bin2hex(random_bytes(6)),
        ])));
        $this->line('LICENSE_PUBLIC_KEY='.base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret)));
        $this->line("SAI1.$payload.".$b64(sodium_crypto_sign_detached($payload, $secret)));

        return self::SUCCESS;
    }
}
