<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PushSubscription extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
