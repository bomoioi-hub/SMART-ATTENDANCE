<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class LicenseHash extends Command
{
    protected $signature = 'license:hash';

    protected $description = 'Membuat hash license key untuk LICENSE_KEY_HASH tanpa menampilkan atau menyimpan key';

    public function handle(): int
    {
        $key = (string) $this->secret('License key');
        if (strlen($key) < 8 || $key !== $this->secret('Ulangi license key')) {
            $this->error('Key terlalu pendek atau tidak sama.');

            return self::FAILURE;
        }
        $this->line("LICENSE_KEY_HASH='".password_hash($key, PASSWORD_BCRYPT, ['cost' => 13])."'");
        $this->comment('Simpan baris di atas pada .env atau deployment/distribution.env (keduanya diabaikan Git).');

        return self::SUCCESS;
    }
}
