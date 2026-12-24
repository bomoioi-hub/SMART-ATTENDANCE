<?php

namespace App\Services\License;

use App\Models\License;
use App\Services\AuditLogger;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Lisensi aplikasi: trial 30 hari kalender sejak instalasi, atau versi penuh.
 *
 * Dua jalur aktivasi offline: (1) license key yang dicocokkan dengan hash di environment, dan
 * (2) token bertanda tangan Ed25519. Jalur online memakai token yang sama, diambil dari server lisensi.
 */
class LicenseService
{
    private ?License $cached = null;

    public function current(): ?License
    {
        try {
            return $this->cached ??= License::orderBy('id')->first();
        } catch (Throwable) {
            return null;
        }
    }

    public function forget(): void
    {
        $this->cached = null;
    }

    /** Dipanggil sekali saat instalasi. Instalasi ulang pada database yang sama tidak mereset trial. */
    public function initialize(): License
    {
        if ($existing = $this->current()) {
            return $existing;
        }
        $now = now();
        $row = new License([
            'mode' => 'trial',
            'installed_at' => $now,
            'trial_ends_at' => $now->copy()->addDays(config('attendance.license.trial_days')),
            'last_seen_at' => $now,
        ]);
        $row->signature = $this->sign($row);
        $row->save();
        AuditLogger::log('license.trial_started', $row, [], ['trial_ends_at' => (string) $row->trial_ends_at]);

        return $this->cached = $row;
    }

    /** @return 'full'|'trial'|'expired'|'invalid'|'none' */
    public function status(): string
    {
        $row = $this->current();
        if (! $row) {
            return 'none';
        }
        if (! hash_equals($this->sign($row), (string) $row->signature)) {
            return 'invalid'; // baris diubah langsung di database
        }
        if ($row->mode === 'full') {
            return 'full';
        }

        return $this->effectiveNow($row)->lt($row->trial_ends_at) ? 'trial' : 'expired';
    }

    public function isWritable(): bool
    {
        return in_array($this->status(), ['full', 'trial'], true);
    }

    public function daysLeft(): ?int
    {
        $row = $this->current();
        if (! $row || $row->mode === 'full') {
            return null;
        }
        $seconds = $this->effectiveNow($row)->diffInSeconds($row->trial_ends_at, false);

        return max(0, (int) ceil($seconds / 86400));
    }

    /** Teks peringatan pada H-7, H-3, H-1, atau setelah trial berakhir. */
    public function warning(): ?string
    {
        return match ($this->status()) {
            'trial' => ($d = $this->daysLeft()) <= max(config('attendance.license.reminder_days'))
                ? "Masa trial berakhir dalam $d hari. Aktifkan lisensi agar absensi tidak terhenti." : null,
            'expired' => 'Masa trial telah berakhir. Aplikasi berada dalam mode baca-saja: data dapat dilihat dan diekspor, tetapi absensi baru tidak diproses.',
            'invalid' => 'Data lisensi tidak lolos pemeriksaan integritas. Aplikasi berada dalam mode baca-saja sampai lisensi diaktifkan ulang.',
            default => null,
        };
    }

    /** @throws RuntimeException bila key tidak valid */
    public function activate(string $input): License
    {
        $input = trim($input);
        [$method, $fingerprint] = $this->verify($input)
            ?? throw new RuntimeException('License key tidak valid. Periksa kembali huruf besar, huruf kecil, dan simbolnya.');

        $row = $this->current() ?? $this->initialize();
        $before = ['mode' => $row->mode];
        $row->fill([
            'mode' => 'full', 'method' => $method, 'key_fingerprint' => $fingerprint,
            'activated_at' => now(), 'activated_by' => Auth::id(), 'last_seen_at' => now(),
        ]);
        $row->signature = $this->sign($row);
        $row->save();
        AuditLogger::log('license.activated', $row, $before, ['mode' => 'full', 'method' => $method]);

        return $this->cached = $row;
    }

    /** @return array{0:string,1:string}|null */
    public function verify(string $input): ?array
    {
        if ($input === '') {
            return null;
        }
        $fingerprint = substr(hash_hmac('sha256', $input, (string) config('app.key')), 0, 32);
        if (str_starts_with($input, 'SAI1.')) {
            return $this->verifyToken($input) ? ['signed_token', $fingerprint] : null;
        }
        $hash = (string) config('attendance.license.key_hash');
        if ($hash !== '' && password_verify($input, $hash)) {
            return ['key', $fingerprint];
        }
        if ($token = $this->requestOnlineToken($input)) {
            return $this->verifyToken($token) ? ['online', $fingerprint] : null;
        }

        return null;
    }

    /** Token: SAI1.<base64url payload JSON>.<base64url tanda tangan Ed25519>. */
    public function verifyToken(string $token): bool
    {
        if (! function_exists('sodium_crypto_sign_verify_detached')) {
            return false; // aktifkan extension=sodium untuk memakai token bertanda tangan
        }
        $public = base64_decode((string) config('attendance.license.public_key'), true);
        $parts = explode('.', $token);
        if (count($parts) !== 3 || ! $public || strlen($public) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return false;
        }
        $signature = self::unb64($parts[2]);
        if (strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES || ! sodium_crypto_sign_verify_detached($signature, $parts[1], $public)) {
            return false;
        }
        $payload = json_decode(self::unb64($parts[1]), true);
        if (! is_array($payload) || ($payload['product'] ?? '') !== 'smart-attendance-ai') {
            return false;
        }
        if (! empty($payload['host']) && strcasecmp($payload['host'], (string) parse_url((string) config('app.url'), PHP_URL_HOST)) !== 0) {
            return false;
        }

        return empty($payload['activate_before']) || now()->lt($payload['activate_before']);
    }

    private function requestOnlineToken(string $key): ?string
    {
        if (! $url = config('attendance.license.server_url')) {
            return null;
        }
        try {
            $res = Http::timeout(8)->acceptJson()->post($url, [
                'product' => 'smart-attendance-ai', 'key' => $key, 'host' => parse_url((string) config('app.url'), PHP_URL_HOST),
            ]);

            return $res->successful() ? $res->json('token') : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** Memajukan penanda waktu agar jam server yang dimundurkan tidak memperpanjang trial. */
    public function heartbeat(): void
    {
        $row = $this->current();
        if ($row && now()->diffInMinutes($row->last_seen_at, true) > 30 && now()->gt($row->last_seen_at)
            && hash_equals($this->sign($row), (string) $row->signature)) {
            $row->last_seen_at = now();
            $row->signature = $this->sign($row);
            $row->save();
        }
    }

    private function effectiveNow(License $row): CarbonInterface
    {
        return $row->last_seen_at && $row->last_seen_at->gt(now()) ? $row->last_seen_at : now();
    }

    private function sign(License $row): string
    {
        $data = implode('|', [
            $row->mode, $row->method, $row->key_fingerprint,
            $row->installed_at?->format('Y-m-d H:i:s'), $row->trial_ends_at?->format('Y-m-d H:i:s'),
            $row->activated_at?->format('Y-m-d H:i:s'), $row->last_seen_at?->format('Y-m-d H:i:s'),
        ]);

        return hash_hmac('sha256', $data, 'license|'.config('app.key'));
    }

    private static function unb64(string $s): string
    {
        return (string) base64_decode(strtr($s, '-_', '+/'), false);
    }
}
