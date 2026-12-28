<?php

namespace Tests;

use App\Models\Employee;
use App\Models\EmployeePosition;
use App\Models\GeofencePolygon;
use App\Models\Institution;
use App\Models\PrivacyConsent;
use App\Models\User;
use App\Services\Ai\BiometricVault;
use App\Services\Geo\Geometry;
use App\Services\License\LicenseService;
use Database\Seeders\ReferenceSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    protected string $seeder = ReferenceSeeder::class;

    /** Persegi sekitar 220 x 220 m di Medan. */
    protected const RING = [[98.670, 3.584], [98.672, 3.584], [98.672, 3.586], [98.670, 3.586]];

    protected const INSIDE = ['latitude' => 3.585, 'longitude' => 98.671, 'accuracy' => 10];

    protected const OUTSIDE = ['latitude' => 3.595, 'longitude' => 98.671, 'accuracy' => 10];

    protected function setUp(): void
    {
        parent::setUp();
        // Kunci sesi yang tetap: alur kamera terikat pada sesi yang sama dari awal sampai akhir.
        $this->withCredentials()->withCookie(config('session.cookie'), str_repeat('s', 40));
        Institution::create(['name' => 'Institusi Uji']);
        app(LicenseService::class)->initialize();
        $this->travelTo('2026-03-03 08:00:00'); // Selasa, tepat jam masuk
        app(LicenseService::class)->forget();
    }

    protected function user(string $role): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);

        return $u;
    }

    protected function employee(string $role = 'pegawai', array $attrs = []): Employee
    {
        return Employee::factory()->withUser($role)->create($attrs);
    }

    protected function position(string $name, ?string $code = null): int
    {
        return EmployeePosition::firstOrCreate(['name' => $name], ['code' => $code ?? 'J'.(EmployeePosition::max('id') + 1), 'level' => 7])->id;
    }

    protected function area(array $attrs = [], ?array $geometry = null): GeofencePolygon
    {
        $g = Geometry::normalize($geometry ?? ['type' => 'Polygon', 'coordinates' => [self::RING]]);

        return GeofencePolygon::create($attrs + ['name' => 'Area Uji', 'geojson' => json_encode($g), 'area_m2' => Geometry::area($g), ...Geometry::bounds($g)]);
    }

    /** Pegawai yang sudah memberi persetujuan dan memiliki template wajah. */
    protected function enrolled(string $role = 'pegawai', array $attrs = []): Employee
    {
        $e = $this->employee($role, $attrs);
        $this->consent($e);
        app(BiometricVault::class)->store($e, array_fill(0, 128, 0.0883883), 'uji', 0.9);

        return $e;
    }

    protected function consent(Employee $e): void
    {
        foreach (['biometric', 'location'] as $p) {
            PrivacyConsent::create(['user_id' => $e->user_id, 'purpose' => $p, 'policy_version' => config('attendance.privacy_policy_version'), 'granted_at' => now()]);
        }
    }

    /** Meniru AI service termasuk pemeriksaan tanda tangan HMAC dua arah. $final menimpa jawaban finalize. */
    protected function fakeAi(array $final = [], bool $sign = true): void
    {
        Http::swap(new Factory);
        Http::fake(function (Request $r) use ($final, $sign) {
            $secret = config('attendance.ai.secret');
            $path = parse_url($r->url(), PHP_URL_PATH);
            [$ts, $nonce] = [$r->header('X-Timestamp')[0], $r->header('X-Nonce')[0]];
            $this->assertSame(hash_hmac('sha256', implode("\n", [$r->method(), $path, $ts, $nonce, hash('sha256', $r->body())]), $secret), $r->header('X-Signature')[0]);
            [$status, $body] = match (true) {
                str_ends_with($path, '/frames') => [200, ['faces' => 1, 'ready' => true, 'challenge_done' => true, 'step_index' => 3, 'steps_total' => 3, 'step' => null, 'seconds_left' => 30, 'box' => null, 'frame' => [640, 480]]],
                str_ends_with($path, '/finalize') => [200, $final + ['session_id' => explode('/', $path)[3], 'result' => 'passed', 'passed' => true, 'similarity' => 0.82, 'liveness_score' => 0.91, 'passive_score' => 0.95, 'temporal_score' => 0.85, 'active_score' => 1.0, 'quality_score' => 0.8, 'frames' => 40, 'frames_used' => 12, 'details' => [], 'model_version' => 'uji']],
                str_ends_with($path, '/sessions') => [201, ['session_id' => $r['session_id']]],
                default => [200, ['status' => 'ok', 'model_version' => 'uji']],
            };
            $json = json_encode($body);
            $signature = hash_hmac('sha256', implode("\n", [$nonce, (string) $status, hash('sha256', $json)]), $secret);

            return Http::response($json, $status, ['Content-Type' => 'application/json', 'X-Response-Signature' => $sign ? $signature : str_repeat('0', 64)]);
        });
    }

    /** Menjalankan alur kamera lengkap: start, frames, complete. */
    protected function punch(Employee $e, string $type = 'check_in', array $gps = self::INSIDE)
    {
        $this->actingAs($e->user->fresh());
        $s = $this->postJson('/verification', ['purpose' => $type]);
        if ($s->status() !== 201) {
            return $s;
        }
        $f = $this->postJson("/verification/{$s['id']}/frames", ['nonce' => $s['nonce'], 'batch' => 1, 'frames' => [['t' => 1, 'data' => base64_encode('jpeg')]]]);
        $f->assertOk();

        return $this->postJson("/verification/{$s['id']}/complete", ['nonce' => $s['nonce'], 'enrollment' => $type === 'enrollment'] + $gps + ['timestamp' => now()->getTimestampMs()]);
    }
}
