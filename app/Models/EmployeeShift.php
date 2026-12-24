<?php

namespace App\Models;

use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeShift extends Model
{
    use HasActors;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'is_off' => 'boolean',
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class, 'shift_template_id');
    }
}
