<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AttendanceCorrection extends Model
{
    use Approvable, Auditable, HasActors, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'start_date' => 'date',
            'end_date' => 'date',
            'submitted_at' => 'datetime',
            'decided_at' => 'datetime',
            'requested_in' => 'datetime',
            'requested_out' => 'datetime',
            'before' => 'array',
        ];
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(AttendanceRecord::class, 'attendance_record_id');
    }

    public function kindLabel(): string
    {
        return 'Koreksi '.collect(['masuk' => $this->requested_in, 'pulang' => $this->requested_out])
            ->filter()->map(fn ($v, $k) => $k.' '.$v->format('H.i'))->implode(', ');
    }
}
