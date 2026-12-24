<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ApprovalStep extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public const TYPES = [
        'direct_supervisor' => 'Atasan langsung', 'second_supervisor' => 'Atasan tingkat kedua',
        'approving_official' => 'Pejabat penyetuju', 'role' => 'Pemegang role', 'employee' => 'Pegawai tertentu',
    ];
}
