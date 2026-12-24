<?php

namespace App\Models;

use App\Models\Concerns\Approvable;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class OfficialTravelRequest extends Model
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
        ];
    }

    public function polygon(): BelongsTo
    {
        return $this->belongsTo(GeofencePolygon::class, 'geofence_polygon_id');
    }

    public const KINDS = ['dinas_luar' => 'Dinas luar', 'perjalanan_dinas' => 'Perjalanan dinas'];

    public function kindLabel(): string
    {
        return (self::KINDS[$this->kind] ?? $this->kind).' ke '.$this->destination;
    }
}
