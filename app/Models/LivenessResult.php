<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LivenessResult extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'details' => 'array',
        ];
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(LivenessChallenge::class, 'liveness_challenge_id');
    }
}
