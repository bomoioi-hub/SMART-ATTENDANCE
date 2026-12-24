<?php

namespace App\Services\Notify;

use App\Models\Employee;
use App\Models\PushSubscription;
use App\Models\User;
use App\Notifications\SystemNotice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/** Pengiriman notifikasi. Kegagalan kanal luar dicatat di log dan tidak pernah menggagalkan proses utama. */
class Notifier
{
    public function send(User $user, SystemNotice $notice): void
    {
        DB::afterCommit(function () use ($user, $notice) {
            $this->attempt('notifikasi', fn () => $user->notify($notice));
            if (setting('notification.webpush') && config('attendance.webpush.public_key')) {
                $this->attempt('web push', fn () => $this->push($user, $notice));
            }
            if (setting('notification.whatsapp') && config('attendance.whatsapp.token')) {
                $this->attempt('WhatsApp', fn () => $this->whatsapp($user, $notice));
            }
        });
    }

    public function toEmployees(array $employeeIds, SystemNotice $notice): void
    {
        Employee::with('user')->whereIn('id', $employeeIds)->get()->pluck('user')->filter()->each(fn ($u) => $this->send($u, $notice));
    }

    public function toRole(?string $role, SystemNotice $notice): void
    {
        User::whereHas('roles', fn ($q) => $q->where('name', $role))->where('is_active', true)->get()->each(fn ($u) => $this->send($u, $notice));
    }

    public function toPermission(string $permission, SystemNotice $notice): void
    {
        User::permission($permission)->where('is_active', true)->get()->each(fn ($u) => $this->send($u, $notice));
    }

    private function push(User $user, SystemNotice $notice): void
    {
        $subs = $user->pushSubscriptions;
        if ($subs->isEmpty()) {
            return;
        }
        $push = new WebPush(['VAPID' => ['subject' => config('attendance.webpush.subject'), 'publicKey' => config('attendance.webpush.public_key'), 'privateKey' => config('attendance.webpush.private_key')]]);
        foreach ($subs as $s) {
            $push->queueNotification(Subscription::create(['endpoint' => $s->endpoint, 'keys' => ['p256dh' => $s->public_key, 'auth' => $s->auth_token]]),
                json_encode(['title' => $notice->title, 'body' => $notice->body, 'url' => $notice->url]));
        }
        foreach ($push->flush() as $report) {
            if ($report->isSubscriptionExpired()) {
                PushSubscription::where('endpoint_hash', hash('sha256', $report->getEndpoint()))->delete();
            }
        }
    }

    /** WhatsApp Business Cloud API resmi. Pesan proaktif wajib memakai template yang disetujui Meta. */
    private function whatsapp(User $user, SystemNotice $notice): void
    {
        $phone = preg_replace('/\D/', '', (string) $user->employee?->phone);
        if (strlen($phone) < 9 || ! config('attendance.whatsapp.template')) {
            return;
        }
        $phone = str_starts_with($phone, '0') ? '62'.substr($phone, 1) : $phone;
        $cfg = config('attendance.whatsapp');
        Http::withToken($cfg['token'])->timeout(8)->post("https://graph.facebook.com/{$cfg['version']}/{$cfg['phone_id']}/messages", [
            'messaging_product' => 'whatsapp', 'to' => $phone, 'type' => 'template',
            'template' => ['name' => $cfg['template'], 'language' => ['code' => 'id'], 'components' => [['type' => 'body', 'parameters' => [
                ['type' => 'text', 'text' => $notice->title], ['type' => 'text', 'text' => $notice->body],
            ]]]],
        ])->throw();
    }

    private function attempt(string $channel, callable $fn): void
    {
        try {
            $fn();
        } catch (Throwable $e) {
            Log::warning("Pengiriman $channel gagal: ".$e->getMessage());
        }
    }
}
