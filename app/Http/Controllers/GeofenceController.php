<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\EmployeeLocationAccess;
use App\Models\GeofencePolygon;
use App\Models\OrganizationalUnit;
use App\Models\WorkLocation;
use App\Services\AuditLogger;
use App\Services\Geo\Geometry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class GeofenceController extends Controller
{
    public function index()
    {
        $rows = GeofencePolygon::with(['workLocation', 'access.employee', 'access.unit'])->orderBy('name')->get();

        return view('geofences.index', ['rows' => $rows, 'areas' => $rows->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'color' => $p->is_active ? $p->color : '#8a948f', 'geometry' => $p->geometry()])->values()]);
    }

    public function create()
    {
        return view('geofences.form', $this->data(new GeofencePolygon(['color' => '#0b6e4f', 'is_active' => true, 'access_mode' => 'all'])));
    }

    public function store(Request $request)
    {
        $p = $this->persist($request, new GeofencePolygon);

        return redirect()->route('geofences.edit', $p)->with('success', 'Area disimpan. Anda dapat menguji sebuah titik di panel kanan.');
    }

    public function edit(GeofencePolygon $polygon)
    {
        return view('geofences.form', $this->data($polygon->load('access.employee')));
    }

    public function update(Request $request, GeofencePolygon $polygon)
    {
        $this->guardMultiSite($polygon);
        $this->persist($request, $polygon);

        return back()->with('success', 'Perubahan area disimpan.');
    }

    public function destroy(GeofencePolygon $polygon)
    {
        $this->guardMultiSite($polygon);
        $polygon->delete();

        return redirect()->route('geofences.index')->with('success', 'Area dihapus.');
    }

    public function toggle(GeofencePolygon $polygon)
    {
        $this->guardMultiSite($polygon);
        $polygon->update(['is_active' => ! $polygon->is_active]);

        return back()->with('success', $polygon->is_active ? 'Area diaktifkan.' : 'Area dinonaktifkan.');
    }

    /** Menguji satu titik dengan validasi server yang sama dengan absensi. */
    public function test(Request $request, GeofencePolygon $polygon)
    {
        $d = $request->validate(['latitude' => 'required|numeric|between:-90,90', 'longitude' => 'required|numeric|between:-180,180']);
        $g = $polygon->geometry();
        $inside = Geometry::contains($g, $d['latitude'], $d['longitude']);

        return response()->json(['inside' => $inside, 'distance' => round(Geometry::distanceToBoundary($g, $d['latitude'], $d['longitude']), 1), 'tolerance' => setting('attendance.polygon_tolerance'), 'usable_now' => $polygon->isUsableAt(now())]);
    }

    /** Lokasi absen supervisor hanya boleh diubah Super Admin; tanpa ini batasnya dapat digeser oleh peran lain. */
    private function guardMultiSite(GeofencePolygon $p): void
    {
        abort_if($p->is_multi_site && ! auth()->user()->isSuperAdmin(), 403, 'Lokasi absen supervisor hanya dapat diubah oleh Super Admin.');
    }

    /** Menambah atau melepas pegawai berjabatan supervisor dari suatu area hanya boleh dilakukan Super Admin. */
    private function guardAssignments(Request $request, GeofencePolygon $p, array $employees): void
    {
        if ($request->user()->isSuperAdmin()) {
            return;
        }
        $new = array_map('intval', $employees);
        $old = $p->exists ? $p->access()->whereNotNull('employee_id')->pluck('employee_id')->map('intval')->all() : [];
        $spv = Employee::findMany([...array_diff($new, $old), ...array_diff($old, $new)])->filter->isMultiSite();
        if ($spv->isNotEmpty()) {
            throw ValidationException::withMessages(['employees' => 'Penugasan area untuk jabatan supervisor ('.$spv->pluck('name')->implode(', ').') hanya dapat diubah oleh Super Admin.']);
        }
    }

    private function persist(Request $request, GeofencePolygon $p): GeofencePolygon
    {
        $request->merge(['is_active' => $request->boolean('is_active'), 'is_travel_area' => $request->boolean('is_travel_area'), 'is_multi_site' => $request->boolean('is_multi_site')]);
        abort_if($request->boolean('is_multi_site') && ! $request->user()->isSuperAdmin(), 403, 'Hanya Super Admin yang dapat mendaftarkan lokasi absen supervisor.');
        $d = $request->validate([
            'name' => 'required|string|max:255', 'work_location_id' => ['nullable', Rule::exists('work_locations', 'id')->withoutTrashed()], 'geojson' => 'required|json|max:1000000',
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'], 'access_mode' => 'required|in:all,restricted', 'is_active' => 'boolean', 'is_travel_area' => 'boolean', 'is_multi_site' => ['boolean', Rule::prohibitedIf($request->boolean('is_multi_site') && $request->boolean('is_travel_area'))],
            'active_days' => 'nullable|array', 'active_days.*' => 'integer|between:1,7', 'time_start' => 'nullable|required_with:time_end|date_format:H:i', 'time_end' => 'nullable|required_with:time_start|date_format:H:i',
            'valid_from' => 'nullable|date', 'valid_until' => 'nullable|date|after_or_equal:valid_from',
            'units' => 'nullable|array', 'units.*' => Rule::exists('organizational_units', 'id')->withoutTrashed(), 'employees' => 'nullable|array|max:500', 'employees.*' => Rule::exists('employees', 'id')->withoutTrashed(),
        ], ['geojson.required' => 'Gambar area pada peta terlebih dahulu.', 'is_multi_site.prohibited' => 'Area khusus dinas luar tidak dapat sekaligus menjadi lokasi absen supervisor.']);
        try {
            $g = Geometry::normalize(json_decode($d['geojson'], true) ?? []);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['geojson' => $e->getMessage()]);
        }
        $units = $d['units'] ?? [];
        $employees = $d['employees'] ?? [];
        $this->guardAssignments($request, $p, $employees);
        unset($d['units'], $d['employees']);
        $d['active_days'] = isset($d['active_days']) && count($d['active_days']) < 7 ? array_map('intval', $d['active_days']) : null;

        return DB::transaction(function () use ($p, $d, $g, $units, $employees) {
            $p->fill([...$d, 'geojson' => json_encode($g), 'area_m2' => Geometry::area($g), ...Geometry::bounds($g)])->save();
            $before = $p->access()->get(['employee_id', 'unit_id'])->toArray();
            $p->access()->where(fn ($q) => $q->whereNotNull('unit_id')->whereNotIn('unit_id', $units))->orWhere(fn ($q) => $q->where('geofence_polygon_id', $p->id)->whereNotNull('employee_id')->whereNotIn('employee_id', $employees))->delete();
            foreach ($units as $id) {
                EmployeeLocationAccess::firstOrCreate(['geofence_polygon_id' => $p->id, 'unit_id' => $id]);
            }
            foreach ($employees as $id) {
                EmployeeLocationAccess::firstOrCreate(['geofence_polygon_id' => $p->id, 'employee_id' => $id]);
            }
            $after = $p->access()->get(['employee_id', 'unit_id'])->toArray();
            if ($before != $after) {
                AuditLogger::log('geofence.access_changed', $p, ['access' => $before], ['access' => $after]);
            }

            return $p;
        });
    }

    private function data(GeofencePolygon $p): array
    {
        return [
            'p' => $p, 'locations' => WorkLocation::where('is_active', true)->orderBy('name')->pluck('name', 'id'), 'units' => OrganizationalUnit::where('is_active', true)->orderBy('name')->pluck('name', 'id'),
            'others' => GeofencePolygon::where('is_active', true)->when($p->id, fn ($q) => $q->whereKeyNot($p->id))->get()->map(fn ($x) => ['name' => $x->name, 'color' => $x->color, 'geometry' => $x->geometry()])->values(),
        ];
    }
}
