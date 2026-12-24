<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AttendanceVerification extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function challenge(): BelongsTo
    {
        return $this->belongsTo(LivenessChallenge::class, 'liveness_challenge_id');
    }
}
