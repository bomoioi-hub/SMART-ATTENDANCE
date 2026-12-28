<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class GeofencePolygon extends Model
{
    use Auditable, HasActors, SoftDeletes;

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected $attributes = ['is_active' => true, 'access_mode' => 'all', 'is_travel_area' => false, 'is_multi_site' => false];

    protected function casts(): array
    {
        return [
            'active_days' => 'array',
            'is_active' => 'boolean',
            'is_travel_area' => 'boolean',
            'is_multi_site' => 'boolean',
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    public function workLocation(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class);
    }

    public function access(): HasMany
    {
        return $this->hasMany(EmployeeLocationAccess::class);
    }

    public function geometry(): array
    {
        return json_decode($this->geojson, true) ?? [];
    }

    /** Apakah area dipakai pada waktu tertentu (hari, jam, dan masa berlaku). */
    public function isUsableAt(CarbonInterface $at): bool
    {
        if (! $this->is_active) {
            return false;
        }
        if ($this->valid_from && $at->lt($this->valid_from->startOfDay())) {
            return false;
        }
        if ($this->valid_until && $at->gt($this->valid_until->endOfDay())) {
            return false;
        }
        if ($this->active_days && ! in_array($at->dayOfWeekIso, array_map('intval', $this->active_days), true)) {
            return false;
        }
        if ($this->time_start && $this->time_end) {
            $now = $at->format('H:i:s');

            return $this->time_start <= $this->time_end
                ? $now >= $this->time_start && $now <= $this->time_end
                : $now >= $this->time_start || $now <= $this->time_end;
        }

        return true;
    }
}
