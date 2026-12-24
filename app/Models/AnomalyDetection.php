<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AnomalyDetection extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'evidence' => 'array',
            'occurred_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    public const TYPES = [
        'face_mismatch' => 'Wajah tidak cocok', 'liveness_failed' => 'Liveness gagal',
        'duplicate' => 'Absensi ganda', 'new_device' => 'Perangkat belum terdaftar',
        'shared_device' => 'Satu perangkat, banyak akun', 'gps_accuracy' => 'Akurasi GPS mencurigakan',
        'mock_location' => 'Indikasi lokasi tiruan', 'location_inconsistent' => 'Lokasi tidak konsisten',
        'clock_skew' => 'Selisih waktu perangkat', 'impossible_travel' => 'Perpindahan tidak wajar',
        'repeated_correction' => 'Koreksi berulang', 'repeated_failure' => 'Kegagalan verifikasi berulang',
        'replay' => 'Indikasi replay', 'pattern' => 'Pola kehadiran menyimpang (ML)',
    ];

    public const RISKS = ['low' => 'Risiko rendah', 'medium' => 'Risiko sedang', 'high' => 'Risiko tinggi'];

    public const STATUSES = ['open' => 'Baru', 'under_review' => 'Sedang diperiksa', 'verified' => 'Terverifikasi', 'false_positive' => 'False positive'];

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
