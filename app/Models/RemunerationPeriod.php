<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemunerationPeriod extends Model
{
    use Auditable, HasActors;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'rules_snapshot' => 'array',
            'approved_at' => 'datetime',
        ];
    }

    public function results(): HasMany
    {
        return $this->hasMany(RemunerationResult::class);
    }

    public function submitter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public const STATUSES = ['simulated' => 'Simulasi', 'submitted' => 'Menunggu persetujuan', 'approved' => 'Disetujui (final)'];
}
