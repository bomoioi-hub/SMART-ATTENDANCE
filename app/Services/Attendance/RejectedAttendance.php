<?php

namespace App\Services\Attendance;

use App\Models\AttendanceEvent;

/** Verifikasi wajah lolos tetapi lokasi ditolak; membawa kejadian agar antarmuka dapat menampilkan peta. */
class RejectedAttendance extends AttendanceException
{
    public AttendanceEvent $event;
}
