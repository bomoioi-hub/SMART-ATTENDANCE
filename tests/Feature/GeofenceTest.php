<?php

namespace Tests\Feature;

use App\Models\GeofencePolygon;
use App\Models\OrganizationalUnit;
use App\Services\Geo\GeofenceService;
use App\Services\Geo\Geometry;
use App\Services\SettingStore;
use Tests\TestCase;

class GeofenceTest extends TestCase
{
    public function test_polygon_creation_validation_and_editing(): void
    {
        $this->actingAs($this->user('admin-kepegawaian'));
        $unit = OrganizationalUnit::create(['code' => 'U', 'name' => 'Unit']);
        $form = ['name' => 'Kampus', 'color' => '#0b6e4f', 'access_mode' => 'restricted', 'is_active' => 1, 'units' => [$unit->id], 'geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [self::RING]])];
        $this->post('/geofences', $form)->assertSessionHasNoErrors();
        $p = GeofencePolygon::first();
        $this->assertEqualsWithDelta(222.4 * 222, $p->area_m2, 300);
        $this->assertSame($p->geometry()['coordinates'][0][0], $p->geometry()['coordinates'][0][4], 'Cincin polygon harus tertutup');
        $this->assertSame([3.584, 98.67], [$p->min_lat, $p->min_lng]);

        $bow = [[98.670, 3.584], [98.672, 3.586], [98.672, 3.584], [98.670, 3.586]];
        $this->post('/geofences', ['geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [$bow]])] + $form)->assertSessionHasErrors('geojson');
        $swapped = array_map(fn ($c) => [$c[1], $c[0]], self::RING); // [lat, lng]: latitude 98 tidak mungkin
        $this->post('/geofences', ['geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [$swapped]])] + $form)->assertSessionHasErrors('geojson');
        $this->put("/geofences/{$p->id}", ['name' => 'Kampus Baru', 'units' => []] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['Kampus Baru', 0], [$p->fresh()->name, $p->access()->count()]);
        $this->postJson("/geofences/{$p->id}/test", ['latitude' => 3.585, 'longitude' => 98.671])->assertJson(['inside' => true]);
    }

    public function test_point_in_polygon_hole_multipolygon_and_distance(): void
    {
        $hole = [[98.6706, 3.5846], [98.6714, 3.5846], [98.6714, 3.5854], [98.6706, 3.5854]];
        $g = Geometry::normalize(['type' => 'Polygon', 'coordinates' => [self::RING, $hole]]);
        $this->assertTrue(Geometry::contains($g, 3.5842, 98.6702));
        $this->assertFalse(Geometry::contains($g, 3.585, 98.671), 'Titik di dalam lubang berada di luar area');
        $this->assertFalse(Geometry::contains($g, 98.6702, 3.5842), 'Urutan lat/lng tidak boleh tertukar');
        $far = array_map(fn ($c) => [$c[0] + 0.01, $c[1]], self::RING);
        $m = Geometry::normalize(['type' => 'MultiPolygon', 'coordinates' => [[self::RING], [$far]]]);
        $this->assertTrue(Geometry::contains($m, 3.585, 98.681));
        $this->assertFalse(Geometry::contains($m, 3.585, 98.676));
        // 0,001 derajat lintang di utara batas = sekitar 111 m
        $this->assertEqualsWithDelta(111.2, Geometry::distanceToBoundary($m, 3.587, 98.671), 0.5);
        // Bentuk L (tidak beraturan)
        $l = Geometry::normalize(['type' => 'Polygon', 'coordinates' => [[[0, 0], [3, 0], [3, 1], [1, 1], [1, 3], [0, 3]]]]);
        $this->assertTrue(Geometry::contains($l, 2, 0.5));
        $this->assertFalse(Geometry::contains($l, 2, 2));
    }

    public function test_outside_tolerance_and_accuracy_policies(): void
    {
        $this->area();
        $e = $this->employee();
        $eval = fn ($lat, $lng, $acc) => app(GeofenceService::class)->evaluate($e, $lat, $lng, $acc, now());
        $this->assertSame('accepted', $eval(3.585, 98.671, 10)['decision']);
        $out = $eval(3.595, 98.671, 10);
        $this->assertSame(['rejected', 'outside', GeofenceService::OUTSIDE_MESSAGE], [$out['decision'], $out['result'], $out['message']]);
        $this->assertSame('tolerance', $eval(3.58605, 98.671, 10)['result']); // 5,6 m di luar, toleransi 10 m
        $this->assertSame('outside', $eval(3.5862, 98.671, 10)['result']);     // 22 m
        $this->assertSame(['pending', 'low_accuracy'], array_values(array_slice($eval(3.585, 98.671, 400), 0, 2)));
        $this->assertSame('rejected', $eval(3.700, 98.671, 400)['decision'], 'Akurasi buruk tidak menolong posisi yang jelas jauh');
        $this->assertSame(['pending', 'no_gps'], array_values(array_slice($eval(null, null, null), 0, 2)));
        $s = app(SettingStore::class);
        $s->put('attendance.gps_low_accuracy_policy', 'reject');
        $s->put('attendance.gps_unavailable_policy', 'reject');
        $this->assertSame('rejected', $eval(3.585, 98.671, 400)['decision']);
        $this->assertSame('rejected', $eval(null, null, null)['decision']);
    }

    public function test_access_by_unit_employee_and_time(): void
    {
        $parent = OrganizationalUnit::create(['code' => 'P', 'name' => 'P']);
        $child = OrganizationalUnit::create(['code' => 'C', 'name' => 'C', 'parent_id' => $parent->id]);
        [$open, $unitArea, $own] = [$this->area(['name' => 'Terbuka']), $this->area(['name' => 'Unit', 'access_mode' => 'restricted']), $this->area(['name' => 'Khusus', 'access_mode' => 'restricted'])];
        $unitArea->access()->create(['unit_id' => $parent->id]);
        [$a, $b] = [$this->employee('pegawai', ['unit_id' => $child->id]), $this->employee()];
        $names = fn ($e, $at = null) => app(GeofenceService::class)->allowedPolygons($e->fresh(), $at ?? now())->pluck('name')->all();
        $this->assertSame(['Terbuka', 'Unit'], $names($a));
        $this->assertSame(['Terbuka'], $names($b));
        $own->access()->create(['employee_id' => $b->id]);
        $this->assertSame(['Khusus'], $names($b), 'Penugasan langsung bersifat membatasi');
        $own->update(['active_days' => [2], 'time_start' => '07:00', 'time_end' => '10:00']);
        $this->assertSame(['Khusus'], $names($b));
        $this->assertSame([], $names($b, now()->setTime(12, 0)));
        $this->assertSame([], $names($b, now()->addDay()));
    }

    public function test_supervisor_uses_only_extra_areas_registered_by_super_admin(): void
    {
        $this->area(['name' => 'Kantor']);
        $this->area(['name' => 'Cabang belum terdaftar', 'access_mode' => 'restricted']);
        $this->area(['name' => 'Cabang A', 'access_mode' => 'restricted', 'is_multi_site' => true]);
        $b = $this->area(['name' => 'Cabang B', 'access_mode' => 'restricted', 'is_multi_site' => true]);
        $names = fn ($e) => app(GeofenceService::class)->allowedPolygons($e->fresh(), now())->pluck('name')->all();
        $spv = $this->employee('pegawai', ['position_id' => $this->position('Supervisor')]);
        $this->assertSame(['Kantor', 'Cabang A', 'Cabang B'], $names($spv));
        foreach (['Supervisor Gudang', 'SPV', 'S.V.P.', 'supervisor-malam'] as $name) {
            $this->assertContains('Cabang A', $names($this->employee('pegawai', ['position_id' => $this->position($name)])), $name);
        }
        $this->assertContains('Cabang A', $names($this->employee('pegawai', ['position_id' => $this->position('Pengawas lapangan', 'SPV-01')])));
        foreach (['Staf', 'Asisten Supervisor', 'Supervisory', 'Kepala unit'] as $name) {
            $this->assertSame(['Kantor'], $names($this->employee('pegawai', ['position_id' => $this->position($name)])), $name);
        }
        $this->assertSame(['Kantor'], $names($this->employee('pegawai', ['rank' => 'Supervisor'])), 'Yang menentukan jabatan, bukan pangkat');
        $spv->locationAccess()->create(['geofence_polygon_id' => GeofencePolygon::firstWhere('name', 'Kantor')->id]);
        $b->update(['is_active' => false]);
        $this->assertSame(['Kantor', 'Cabang A'], $names($spv), 'Penugasan langsung ditambah lokasi supervisor yang aktif');
        app(SettingStore::class)->put('attendance.multi_site_positions', null);
        $this->assertSame(['Kantor'], $names($spv));
        $this->assertSame(['Kantor'], $names($this->employee()));
    }

    public function test_only_super_admin_registers_or_changes_supervisor_areas(): void
    {
        $form = ['name' => 'Cabang', 'color' => '#0b6e4f', 'access_mode' => 'restricted', 'is_active' => 1, 'is_multi_site' => 1, 'geojson' => json_encode(['type' => 'Polygon', 'coordinates' => [self::RING]])];
        [$hr, $super] = [$this->user('admin-kepegawaian'), $this->user('super-admin')];
        $this->actingAs($hr)->post('/geofences', $form)->assertForbidden();
        $this->assertDatabaseCount('geofence_polygons', 0);
        $this->get('/geofences/create')->assertOk()->assertDontSee('is_multi_site');

        $this->actingAs($super)->get('/geofences/create')->assertOk()->assertSee('is_multi_site');
        $this->post('/geofences', ['is_travel_area' => 1] + $form)->assertSessionHasErrors('is_multi_site');
        $this->post('/geofences', $form)->assertSessionHasNoErrors();
        $p = GeofencePolygon::sole();
        $this->assertTrue($p->is_multi_site);
        $this->get('/geofences')->assertOk()->assertSee('Lokasi absen supervisor');

        $this->actingAs($hr);
        $this->put("/geofences/{$p->id}", ['is_multi_site' => 0, 'name' => 'Digeser'] + $form)->assertForbidden();
        $this->post("/geofences/{$p->id}/toggle")->assertForbidden();
        $this->delete("/geofences/{$p->id}")->assertForbidden();
        $this->assertSame(['Cabang', true, true], [$p->fresh()->name, $p->fresh()->is_active, $p->fresh()->is_multi_site]);
        $this->get("/geofences/{$p->id}/edit")->assertOk()->assertSee('Hanya Super Admin')->assertDontSee('Simpan area');
        $spv = $this->employee('pegawai', ['position_id' => $this->position('Supervisor')]);
        $this->get("/employees/{$spv->id}")->assertOk()->assertSee('Lokasi absen supervisor')->assertSee('Cabang');
        $this->get("/employees/{$spv->id}/edit")->assertOk()->assertSee('Jabatan supervisor boleh absen');

        $this->actingAs($super)->put("/geofences/{$p->id}", ['is_multi_site' => 0] + $form)->assertSessionHasNoErrors();
        $this->assertFalse($p->fresh()->is_multi_site);
    }

    public function test_only_super_admin_assigns_supervisors_to_areas(): void
    {
        [$a, $b] = [$this->area(['name' => 'A']), $this->area(['name' => 'B'])];
        [$hr, $super] = [$this->user('admin-kepegawaian'), $this->user('super-admin')];
        $spv = $this->employee('pegawai', ['position_id' => $this->position('Supervisor')]);
        $staff = $this->employee('pegawai', ['position_id' => $this->position('Staf')]);
        $ids = fn ($e) => $e->locationAccess()->orderBy('geofence_polygon_id')->pluck('geofence_polygon_id')->all();
        $emp = fn ($e, array $x = []) => $x + ['employee_number' => $e->employee_number, 'name' => $e->name, 'position_id' => $e->position_id, 'is_active' => 1];
        $geo = fn ($p, array $employees) => ['name' => $p->name, 'color' => '#0b6e4f', 'access_mode' => 'all', 'is_active' => 1, 'employees' => $employees, 'geojson' => $p->geojson];

        $this->actingAs($super)->put("/employees/{$spv->id}", $emp($spv, ['polygons' => [$a->id]]))->assertSessionHasNoErrors();
        $this->assertSame([$a->id], $ids($spv));

        $this->actingAs($hr)->put("/employees/{$spv->id}", $emp($spv, ['polygons' => [$a->id, $b->id]]))->assertSessionHasErrors('polygons');
        $this->put("/employees/{$spv->id}", $emp($spv, ['position_id' => $this->position('Staf'), 'polygons' => [$b->id]]))->assertSessionHasErrors('polygons');
        $this->post('/employees', ['employee_number' => 'BARU', 'name' => 'Baru', 'position_id' => $this->position('Supervisor'), 'is_active' => 1, 'polygons' => [$a->id]])->assertSessionHasErrors('polygons');
        $this->put("/geofences/{$b->id}", $geo($b, [$spv->id]))->assertSessionHasErrors('employees');
        $this->put("/geofences/{$a->id}", $geo($a, []))->assertSessionHasErrors('employees');
        $this->get("/employees/{$spv->id}/edit")->assertOk()->assertDontSee('polygons[]');
        $this->put("/employees/{$spv->id}", $emp($spv, ['phone' => '0811']))->assertSessionHasNoErrors(); // data lain tetap dapat diubah
        $this->assertSame([[$a->id], '0811'], [$ids($spv), $spv->fresh()->phone]);

        $this->put("/geofences/{$a->id}", $geo($a, [$spv->id, $staff->id]))->assertSessionHasNoErrors(); // supervisor yang sudah ada tidak menghalangi
        $this->assertSame([$a->id], $ids($staff));
        $this->put("/employees/{$staff->id}", $emp($staff, ['position_id' => $this->position('Supervisor'), 'polygons' => [$a->id]]))->assertSessionHasErrors('position_id');
        $this->put("/employees/{$staff->id}", $emp($staff))->assertSessionHasNoErrors();
        $this->put("/employees/{$staff->id}", $emp($staff, ['position_id' => $this->position('Supervisor')]))->assertSessionHasNoErrors();
        $this->assertSame(['Supervisor', []], [$staff->fresh()->position->name, $ids($staff)]);

        $used = $this->employee('pegawai', ['position_id' => $this->position('Pengawas', 'PGW')]);
        $rename = ['code' => 'PGW', 'name' => 'Supervisor Lapangan', 'level' => 7, 'is_active' => 1];
        $this->put("/master/positions/{$used->position_id}", $rename)->assertSessionHasErrors('name');
        $this->put("/master/positions/{$used->position_id}", ['name' => 'Pengawas Lapangan'] + $rename)->assertSessionHasNoErrors();
        $this->actingAs($super)->put("/master/positions/{$used->position_id}", $rename)->assertSessionHasNoErrors();
        $this->assertTrue($used->fresh()->isMultiSite());

        $this->actingAs($super)->put("/geofences/{$b->id}", $geo($b, [$spv->id]))->assertSessionHasNoErrors();
        $this->put("/employees/{$spv->id}", $emp($spv))->assertSessionHasNoErrors();
        $this->assertSame([], $ids($spv));
    }
}
