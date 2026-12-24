<?php

namespace App\Models;

use App\Enums\DayStatus;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AttendanceRecord extends Model
{
    use HasActors;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'scheduled_in' => 'datetime',
            'scheduled_out' => 'datetime',
            'check_in_at' => 'datetime',
            'check_out_at' => 'datetime',
            'is_corrected' => 'boolean',
            'needs_verification' => 'boolean',
            'is_closed' => 'boolean',
            'status' => DayStatus::class,
        ];
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AttendanceEvent::class);
    }

    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(ShiftTemplate::class, 'shift_template_id');
    }
}
