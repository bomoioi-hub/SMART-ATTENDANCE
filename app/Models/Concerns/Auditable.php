<?php

namespace App\Models\Concerns;

use App\Services\AuditLogger;
use Illuminate\Support\Arr;

/** Mencatat create/update/delete ke audit_logs, dengan kolom sensitif disamarkan. */
trait Auditable
{
    /** Alasan perubahan yang ditempelkan ke entri audit berikutnya. */
    public ?string $auditReason = null;

    public static function bootAuditable(): void
    {
        $name = str(class_basename(static::class))->snake()->toString();

        static::created(function ($m) use ($name) {
            AuditLogger::log("$name.created", $m, [], $m->auditable($m->getAttributes()), $m->auditReason);
        });
        static::updated(function ($m) use ($name) {
            $after = Arr::except($m->getChanges(), ['updated_at', 'updated_by', 'last_login_at', 'last_login_ip', 'remember_token']);
            if (! $after) {
                return;
            }
            $before = array_intersect_key($m->getRawOriginal(), $after);
            AuditLogger::log("$name.updated", $m, $m->auditable($before), $m->auditable($after), $m->auditReason);
        });
        static::deleted(function ($m) use ($name) {
            AuditLogger::log("$name.deleted", $m, $m->auditable($m->getRawOriginal()), [], $m->auditReason);
        });
    }

    public function auditable(array $attributes): array
    {
        return Arr::except($attributes, ['created_at', 'updated_at', 'created_by', 'updated_by']);
    }
}
