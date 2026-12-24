<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupHistory extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
