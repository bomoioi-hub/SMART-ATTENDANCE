<?php

namespace App\Enums;

/** Status harian. Status masuk/pulang dan lembur disimpan di kolom terpisah agar dapat hadir bersamaan. */
enum DayStatus: string
{
    case OnTime = 'hadir';
    case Late = 'terlambat';
    case NoCheckIn = 'tidak_absen_masuk';
    case NoCheckOut = 'tidak_absen_pulang';
    case Sick = 'sakit';
    case Permission = 'izin';
    case Leave = 'cuti';
    case Travel = 'dinas_luar';
    case Wfh = 'wfh';
    case Wfa = 'wfa';
    case Absent = 'alpa';
    case Holiday = 'libur';
    case Unscheduled = 'tidak_dijadwalkan';
    case Pending = 'menunggu_verifikasi';

    public function label(): string
    {
        return match ($this) {
            self::OnTime => 'Hadir tepat waktu',
            self::Late => 'Hadir terlambat',
            self::NoCheckIn => 'Tidak absen masuk',
            self::NoCheckOut => 'Tidak absen pulang',
            self::Sick => 'Sakit',
            self::Permission => 'Izin',
            self::Leave => 'Cuti',
            self::Travel => 'Dinas luar',
            self::Wfh => 'Work From Home',
            self::Wfa => 'Work From Anywhere',
            self::Absent => 'Alpa',
            self::Holiday => 'Hari libur',
            self::Unscheduled => 'Tidak dijadwalkan bekerja',
            self::Pending => 'Menunggu verifikasi',
        };
    }

    /** Nada warna untuk lencana di antarmuka. */
    public function tone(): string
    {
        return match ($this) {
            self::OnTime => 'ok',
            self::Late, self::NoCheckIn, self::NoCheckOut, self::Pending => 'warn',
            self::Absent => 'bad',
            self::Holiday, self::Unscheduled => 'mute',
            default => 'info',
        };
    }

    /** Status yang dihitung sebagai hari hadir (bekerja). */
    public static function present(): array
    {
        return [self::OnTime, self::Late, self::NoCheckIn, self::NoCheckOut, self::Travel, self::Wfh, self::Wfa];
    }

    /** @return string[] */
    public static function presentValues(): array
    {
        return array_map(fn ($s) => $s->value, self::present());
    }

    /** Status yang membuat hari itu bukan hari kerja terjadwal. */
    public static function nonWorkingValues(): array
    {
        return [self::Holiday->value, self::Unscheduled->value];
    }

    public static function options(): array
    {
        return array_column(array_map(fn ($s) => ['v' => $s->value, 'l' => $s->label()], self::cases()), 'l', 'v');
    }
}
