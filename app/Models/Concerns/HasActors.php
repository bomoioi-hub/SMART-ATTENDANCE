<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

trait HasActors
{
    public static function bootHasActors(): void
    {
        static::creating(function ($m) {
            $m->created_by ??= Auth::id();
            $m->updated_by ??= Auth::id();
        });
        static::updating(function ($m) {
            if (Auth::id()) {
                $m->updated_by = Auth::id();
            }
        });
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
