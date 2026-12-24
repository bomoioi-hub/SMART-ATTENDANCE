<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ApprovalTask extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
        ];
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'approver_employee_id');
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function requestable(): MorphTo
    {
        return $this->morphTo();
    }
}
