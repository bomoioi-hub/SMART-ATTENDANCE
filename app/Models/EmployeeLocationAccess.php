<?php

namespace App\Models;

use App\Models\Concerns\HasActors;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmployeeLocationAccess extends Model
{
    use HasActors;

    protected $table = 'employee_location_access';

    protected $guarded = []; // semua masukan melewati validate() dengan daftar kolom tegas

    protected function casts(): array
    {
        return [
            'valid_from' => 'date',
            'valid_until' => 'date',
        ];
    }

    public function polygon(): BelongsTo
    {
        return $this->belongsTo(GeofencePolygon::class, 'geofence_polygon_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(OrganizationalUnit::class, 'unit_id');
    }
}
