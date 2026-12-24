<?php

namespace App\Services;

use App\Models\Institution;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Auth;
use Throwable;

/** Pengaturan sistem: nilai dari database, jatuh ke default di config/attendance.php. */
class SettingStore
{
    private ?array $values = null;

    private ?Institution $institution = null;

    public function definitions(): array
    {
        return array_merge(...array_values(array_map(fn ($g) => $g['items'], config('attendance.settings'))));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->load();
        $def = $this->definitions()[$key] ?? null;
        if (! array_key_exists($key, $this->values)) {
            return $def ? $def[2] : $default;
        }

        return match ($def[1] ?? 'text') {
            'number' => (int) $this->values[$key],
            'decimal' => (float) $this->values[$key],
            'boolean' => (bool) $this->values[$key],
            default => $this->values[$key],
        };
    }

    public function put(string $key, mixed $value, ?string $reason = null): void
    {
        $before = $this->get($key);
        SystemSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? (int) $value : $value, 'updated_by' => Auth::id()]);
        $this->values = null;
        $after = $this->get($key);
        if ($before != $after) {
            AuditLogger::log('setting.updated', null, [$key => $before], [$key => $after], $reason);
        }
    }

    public function institution(): Institution
    {
        if ($this->institution) {
            return $this->institution;
        }
        try {
            $row = Institution::first();
        } catch (Throwable) {
            $row = null;
        }
        if ($row) {
            return $this->institution = $row;
        }

        return new Institution(['app_name' => 'SMART ATTENDANCE AI', 'name' => '', 'primary_color' => '#0b6e4f']);
    }

    public function forget(): void
    {
        $this->values = null;
        $this->institution = null;
    }

    private function load(): void
    {
        if ($this->values !== null) {
            return;
        }
        try {
            $this->values = SystemSetting::pluck('value', 'key')->all();
        } catch (Throwable) {
            $this->values = []; // tabel belum ada (sebelum instalasi)
        }
    }
}
