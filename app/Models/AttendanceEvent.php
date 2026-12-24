<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceEvent extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'client_timestamp' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function polygon(): BelongsTo
    {
        return $this->belongsTo(GeofencePolygon::class, 'geofence_polygon_id');
    }

    public function verification(): BelongsTo
    {
        return $this->belongsTo(AttendanceVerification::class, 'attendance_verification_id');
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(RegisteredDevice::class, 'device_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public const TYPES = [
        'check_in' => 'Absen Masuk', 'check_out' => 'Absen Pulang',
        'break_start' => 'Mulai Istirahat', 'break_end' => 'Selesai Istirahat',
        'overtime_in' => 'Mulai Lembur', 'overtime_out' => 'Selesai Lembur',
        'travel_in' => 'Masuk Dinas Luar', 'travel_out' => 'Pulang Dinas Luar',
    ];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
