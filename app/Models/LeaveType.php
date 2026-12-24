<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class LeaveType extends Model
{
    use Auditable, HasActors, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected $attributes = ['is_active' => true];

    protected function casts(): array
    {
        return [
            'requires_document' => 'boolean',
            'is_active' => 'boolean',
        ];
    }
}
