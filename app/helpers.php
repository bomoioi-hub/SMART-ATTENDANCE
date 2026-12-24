<?php

use App\Models\Institution;
use App\Services\SettingStore;

if (! function_exists('setting')) {
    function setting(string $key, mixed $default = null): mixed
    {
        return app(SettingStore::class)->get($key, $default);
    }
}

if (! function_exists('institution')) {
    /** Identitas institusi. Mengembalikan objek kosong bila aplikasi belum dipasang. */
    function institution(): Institution
    {
        return app(SettingStore::class)->institution();
    }
}

if (! function_exists('minutes_text')) {
    function minutes_text(?int $m): string
    {
        $m = (int) $m;

        return $m < 60 ? $m.' mnt' : intdiv($m, 60).' j '.($m % 60 ? ($m % 60).' mnt' : '');
    }
}

if (! function_exists('rupiah')) {
    function rupiah(float|int|string|null $v): string
    {
        return 'Rp'.number_format((float) $v, 0, ',', '.');
    }
}

if (! function_exists('json_script')) {
    /** Data untuk JavaScript sebagai blok JSON yang tidak dieksekusi (sesuai CSP tanpa skrip sebaris). */
    function json_script(string $id, mixed $data): string
    {
        return '<script type="application/json" id="'.e($id).'">'.json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).'</script>';
    }
}

if (! function_exists('file_size_text')) {
    function file_size_text(int|float|null $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        for ($i = 0, $b = (float) $bytes; $b >= 1024 && $i < 4; $i++) {
            $b /= 1024;
        }

        return number_format($b, $i > 1 ? 1 : 0, ',', '.').' '.$units[$i];
    }
}
