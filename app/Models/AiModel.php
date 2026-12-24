<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiModel extends Model
{
    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'metrics' => 'array',
            'baseline_metrics' => 'array',
            'feature_importance' => 'array',
            'beats_baseline' => 'boolean',
            'is_active' => 'boolean',
            'trained_at' => 'datetime',
        ];
    }
}
