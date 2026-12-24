<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class PermissionRequest extends Model
{
    use Approvable, Auditable, HasActors, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
        ];
    }

    public const KINDS = [
        'pribadi' => 'Izin pribadi', 'terlambat' => 'Izin terlambat', 'pulang_awal' => 'Izin pulang awal',
        'tidak_masuk' => 'Izin tidak masuk', 'wfh' => 'Work From Home', 'wfa' => 'Work From Anywhere',
    ];

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
