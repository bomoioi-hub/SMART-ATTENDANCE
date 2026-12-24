<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ApprovalHistory extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'on_behalf_of');
    }

    public function requestable(): MorphTo
    {
        return $this->morphTo();
    }
}
