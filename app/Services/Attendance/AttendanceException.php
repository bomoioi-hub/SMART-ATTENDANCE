<?php

namespace App\Services\Attendance;

use RuntimeException;

/** Penolakan absensi yang alasannya aman ditampilkan kepada pegawai. */
class AttendanceException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 422)
    {
        parent::__construct($message);
    }
}
