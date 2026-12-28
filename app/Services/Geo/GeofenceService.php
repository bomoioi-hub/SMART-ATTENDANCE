<?php

namespace App\Services\Geo;

use App\Models\Employee;
use App\Models\EmployeeLocationAccess;
use App\Models\GeofencePolygon;
use App\Models\OfficialTravelRequest;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class GeofenceService
{
    public const OUTSIDE_MESSAGE = 'Absensi ditolak. Anda berada di luar area absensi yang ditentukan.';

    /**
     * Area yang boleh dipakai pegawai pada waktu tertentu. Penugasan langsung ke pegawai bersifat membatasi:
     * bila ada, hanya area itulah yang berlaku. Selain itu berlaku area unit ditambah area terbuka untuk semua.
     * Jabatan supervisor mendapat tambahan seluruh area yang didaftarkan Super Admin sebagai lokasi absen supervisor.
     */
    public function allowedPolygons(Employee $employee, CarbonInterface $at): Collection
    {
        $valid = fn ($q) => $q->where(fn ($w) => $w->whereNull('valid_from')->orWhereDate('valid_from', '<=', $at))
            ->where(fn ($w) => $w->whereNull('valid_until')->orWhereDate('valid_until', '>=', $at));

        $direct = EmployeeLocationAccess::where('employee_id', $employee->id)->tap($valid)->pluck('geofence_polygon_id');
        $query = GeofencePolygon::where('is_active', true)->where('is_travel_area', false);
        if ($direct->isNotEmpty()) {
            $base = fn ($w) => $w->whereIn('id', $direct);
        } else {
            $units = array_filter(array_unique([...($employee->unit?->ancestorIds() ?? []), ...($employee->subunit?->ancestorIds() ?? [])]));
            $byUnit = EmployeeLocationAccess::whereIn('unit_id', $units)->tap($valid)->pluck('geofence_polygon_id');
            $base = fn ($w) => $w->where('access_mode', 'all')->orWhereIn('id', $byUnit);
        }
        $query->where(fn ($q) => $q->where($base)->when($employee->isMultiSite(), fn ($w) => $w->orWhere('is_multi_site', true)));

        return $query->get()->filter(fn ($p) => $p->isUsableAt($at))->values();
    }

    /**
     * decision: accepted|pending|rejected
     *
     * @return array{decision:string,result:string,message:?string,polygon:?GeofencePolygon,distance:?float}
     */
    public function evaluate(Employee $employee, ?float $lat, ?float $lng, ?float $accuracy, CarbonInterface $at, string $mode = 'office', ?OfficialTravelRequest $travel = null): array
    {
        if ($lat === null || $lng === null || abs($lat) > 90 || abs($lng) > 180) {
            return setting('attendance.gps_unavailable_policy') === 'review'
                ? $this->out('pending', 'no_gps', 'Lokasi tidak tersedia. Absensi dicatat dan menunggu verifikasi admin.')
                : $this->out('rejected', 'no_gps', 'Absensi ditolak. Lokasi tidak tersedia; aktifkan izin lokasi lalu coba lagi.');
        }
        if ($mode === 'remote') {
            return $this->out('accepted', 'remote', null);
        }
        if ($mode === 'travel') {
            $policy = setting('attendance.travel_policy');
            if ($policy === 'free') {
                return $this->out('accepted', 'travel', null);
            }
            if ($policy === 'review' || ! $travel?->polygon) {
                return $this->out('pending', 'travel', 'Absensi dinas luar dicatat dan menunggu verifikasi admin.');
            }
            $areas = collect([$travel->polygon])->filter(fn ($p) => $p->isUsableAt($at));
        } else {
            $areas = $this->allowedPolygons($employee, $at);
        }
        if ($areas->isEmpty()) {
            return $this->out('rejected', 'no_area', 'Belum ada area absensi yang berlaku untuk Anda saat ini. Hubungi admin kepegawaian.');
        }

        $tolerance = (float) setting('attendance.polygon_tolerance');
        $nearest = null;
        foreach ($areas as $polygon) {
            $g = $polygon->geometry();
            $inside = Geometry::contains($g, $lat, $lng);
            $distance = $inside ? 0.0 : Geometry::distanceToBoundary($g, $lat, $lng);
            if ($nearest === null || $distance < $nearest[1]) {
                $nearest = [$polygon, $distance, $inside];
            }
            if ($inside) {
                break;
            }
        }
        [$polygon, $distance, $inside] = $nearest;

        // Posisi yang jelas di luar ditolak lebih dulu; akurasi buruk tidak boleh menjadi jalan pintas ke verifikasi manual.
        $poor = $accuracy === null || $accuracy > (float) setting('attendance.gps_max_accuracy');
        if (! $inside && $distance > $tolerance + ($poor ? min((float) $accuracy, 2000) : 0)) {
            return $this->out('rejected', 'outside', self::OUTSIDE_MESSAGE, $polygon, $distance);
        }
        if ($poor) {
            return setting('attendance.gps_low_accuracy_policy') === 'review'
                ? $this->out('pending', 'low_accuracy', 'Akurasi GPS rendah. Absensi dicatat dan menunggu verifikasi admin.', $polygon, $distance)
                : $this->out('rejected', 'low_accuracy', 'Absensi ditolak. Akurasi GPS '.round((float) $accuracy).' m melampaui batas. Pindah ke tempat terbuka lalu coba lagi.', $polygon, $distance);
        }

        return $this->out('accepted', $inside ? 'inside' : 'tolerance', null, $polygon, $distance);
    }

    private function out(string $decision, string $result, ?string $message, ?GeofencePolygon $polygon = null, ?float $distance = null): array
    {
        return compact('decision', 'result', 'message', 'polygon', 'distance');
    }
}
