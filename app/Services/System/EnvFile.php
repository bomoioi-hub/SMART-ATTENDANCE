<?php

namespace App\Services\System;

use Illuminate\Support\Facades\File;

/** Menulis nilai ke .env tanpa menyentuh baris lain. */
class EnvFile
{
    public static function write(array $values, ?string $path = null): void
    {
        $path ??= base_path('.env');
        $text = File::exists($path) ? File::get($path) : '';
        foreach ($values as $key => $value) {
            $value = str_replace(["\r", "\n"], '', (string) $value);
            $line = $key.'='.self::quote($value);
            $pattern = '/^#?[ \t]*'.preg_quote($key, '/').'=.*$/m';
            $text = preg_match($pattern, $text)
                ? preg_replace_callback($pattern, fn () => $line, $text, 1)
                : rtrim($text)."\n".$line."\n";
        }
        File::put($path, $text);
    }

    /** Kutip tunggal bersifat harfiah (aman untuk hash berisi $); kutip ganda dipakai hanya bila nilainya memuat tanda petik tunggal. */
    private static function quote(string $v): string
    {
        return match (true) {
            $v === '' || (bool) preg_match('/^[A-Za-z0-9_.:\/+=-]+$/', $v) => $v,
            ! str_contains($v, "'") => "'$v'",
            default => '"'.addcslashes($v, '\\"$').'"',
        };
    }
}
