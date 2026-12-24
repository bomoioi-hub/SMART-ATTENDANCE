<?php

namespace App\Services;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

class AuditLogger
{
    /** Kolom yang nilainya tidak pernah boleh masuk audit log. */
    private const REDACT = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes', 'nik', 'embedding', 'license_key', 'token', 'nonce', 'signature', 'api_key', 'secret'];

    public static function log(string $event, ?Model $subject = null, array $before = [], array $after = [], ?string $reason = null, ?string $description = null): void
    {
        $user = Auth::user();
        AuditLog::create([
            'user_id' => $user?->getAuthIdentifier(),
            'user_name' => $user?->name ?? (app()->runningInConsole() ? 'sistem' : null),
            'event' => $event,
            'auditable_type' => $subject ? $subject->getMorphClass() : null,
            'auditable_id' => $subject?->getKey(),
            'description' => $description,
            'before' => self::redact($before) ?: null,
            'after' => self::redact($after) ?: null,
            'reason' => $reason ?? (app()->runningInConsole() ? null : request()->input('change_reason')),
            'ip_address' => request()->ip(),
            'user_agent' => mb_substr((string) request()->userAgent(), 0, 500),
            'created_at' => now(),
        ]);
    }

    public static function redact(array $data): array
    {
        foreach ($data as $k => $v) {
            if (in_array(strtolower((string) $k), self::REDACT, true)) {
                $data[$k] = $v === null ? null : '[disamarkan]';
            } elseif (is_array($v)) {
                $data[$k] = self::redact($v);
            }
        }

        return $data;
    }
}
