<?php

namespace App\Console\Commands;

use App\Services\System\EnvFile;
use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID as Keys;

class Vapid extends Command
{
    protected $signature = 'attendance:vapid';

    protected $description = 'Membuat kunci VAPID untuk web push';

    public function handle(): int
    {
        if (config('attendance.webpush.public_key') && ! $this->confirm('Kunci sudah ada. Menggantinya membatalkan semua langganan push. Lanjutkan?')) {
            return self::SUCCESS;
        }
        $k = Keys::createVapidKeys();
        EnvFile::write(['VAPID_PUBLIC_KEY' => $k['publicKey'], 'VAPID_PRIVATE_KEY' => $k['privateKey']]);
        $this->info('Kunci VAPID disimpan di .env.');

        return self::SUCCESS;
    }
}
