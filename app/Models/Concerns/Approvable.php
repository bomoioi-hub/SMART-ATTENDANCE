<?php

namespace App\Models\Concerns;

use App\Models\ApprovalHistory;
use App\Models\ApprovalTask;
use App\Models\Employee;
use App\Services\Approval\RequestTypes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** Perilaku bersama seluruh jenis pengajuan. */
trait Approvable
{
    public const STATUS_LABELS = [
        'draft' => 'Draft', 'submitted' => 'Diajukan', 'pending' => 'Menunggu persetujuan',
        'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }

    public function tasks(): MorphMany
    {
        return $this->morphMany(ApprovalTask::class, 'requestable')->orderBy('sequence');
    }

    public function approvals(): MorphMany
    {
        return $this->morphMany(ApprovalHistory::class, 'requestable')->orderBy('id');
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function requestType(): string
    {
        return array_search(static::class, RequestTypes::MODELS, true);
    }
}
