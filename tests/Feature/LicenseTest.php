<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\License;
use App\Services\License\LicenseService;
use Tests\TestCase;

class LicenseTest extends TestCase
{
    private const KEY = 'KunciUji-#42!';

    private function service(): LicenseService
    {
        app()->forgetScopedInstances();

        return app(LicenseService::class);
    }

    public function test_trial_lasts_thirty_calendar_days(): void
    {
        License::query()->delete();
        $this->travelTo('2026-05-01 09:15:00');
        $row = $this->service()->initialize();
        $this->assertEquals('2026-05-31 09:15:00', $row->trial_ends_at->toDateTimeString());
        $this->assertSame(['trial', 30], [$this->service()->status(), $this->service()->daysLeft()]);
        $this->travelTo('2026-05-31 09:14:59');
        $this->assertSame(['trial', 1], [$this->service()->status(), $this->service()->daysLeft()]);
        $this->travelTo('2026-05-31 09:15:00');
        $this->assertSame(['expired', 0], [$this->service()->status(), $this->service()->daysLeft()]);
        // Memasang ulang pada database yang sama tidak mengulang trial.
        $this->assertEquals($row->id, $this->service()->initialize()->id);
        $this->assertSame('expired', $this->service()->status());
    }

    public function test_warnings_and_clock_rollback(): void
    {
        License::query()->delete();
        $this->travelTo('2026-05-01 09:00:00');
        $this->service()->initialize();
        $this->travelTo('2026-05-20 09:00:00');
        $this->assertNull($this->service()->warning());
        $this->travelTo('2026-05-25 09:00:00');
        $this->assertStringContainsString('6 hari', $this->service()->warning());
        $this->travelTo('2026-06-10 09:00:00');
        $this->service()->heartbeat();
        $this->travelTo('2026-05-02 09:00:00'); // jam server dimundurkan
        $this->assertSame('expired', $this->service()->status());
    }

    public function test_expired_trial_is_read_only_and_keeps_data(): void
    {
        $this->area();
        $e = $this->enrolled();
        $admin = $this->user('super-admin');
        $this->fakeAi();
        $this->punch($e)->assertOk();
        $this->travelTo(License::first()->trial_ends_at->copy()->addDay()->setTime(8, 0));
        $this->travel(now()->isWeekend() ? 3 : 0)->days();
        app()->forgetScopedInstances();
        $this->punch($e)->assertStatus(423);
        $this->actingAs($admin)->post('/master/departments', ['code' => 'A', 'name' => 'B'])->assertSessionHas('error');
        $this->assertDatabaseMissing('departments', ['code' => 'A']);
        $this->assertDatabaseCount('attendance_records', 1);
        $this->get('/employees')->assertOk()->assertSee('baca-saja');
        $this->get('/reports/monthly/export/xlsx?from=2026-01-01&until=2026-12-31')->assertOk();
    }

    public function test_key_activation(): void
    {
        config(['attendance.license.key_hash' => password_hash(self::KEY, PASSWORD_BCRYPT, ['cost' => 4])]);
        $this->actingAs($this->user('super-admin'));
        $this->post('/license', ['license_key' => 'salah-sekali'])->assertSessionHasErrors('license_key');
        $this->assertSame('trial', License::first()->mode);
        $this->post('/license', ['license_key' => self::KEY])->assertSessionHas('success');
        $this->assertSame('full', $this->service()->status());
        $this->travel(400)->days();
        $this->assertSame('full', $this->service()->status());
        // Key asli tidak tersimpan di mana pun.
        $this->assertStringNotContainsString(self::KEY, License::all()->toJson().AuditLog::all()->toJson());
    }

    public function test_signed_token_and_tampering(): void
    {
        $pair = sodium_crypto_sign_keypair();
        config(['attendance.license.public_key' => base64_encode(sodium_crypto_sign_publickey($pair))]);
        $b = fn ($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $make = function (array $p) use ($pair, $b) {
            $body = $b(json_encode($p));

            return "SAI1.$body.".$b(sodium_crypto_sign_detached($body, sodium_crypto_sign_secretkey($pair)));
        };
        $s = $this->service();
        $this->assertTrue($s->verifyToken($make(['product' => 'smart-attendance-ai'])));
        $this->assertFalse($s->verifyToken($make(['product' => 'lain'])));
        $this->assertFalse($s->verifyToken($make(['product' => 'smart-attendance-ai', 'host' => 'lain.example.org'])));
        $this->assertFalse($s->verifyToken(substr($make(['product' => 'smart-attendance-ai']), 0, -4).'AAAA'));

        \DB::table('licenses')->update(['mode' => 'full']); // mengubah database langsung
        $this->assertSame('invalid', $this->service()->status());
        $this->assertFalse($this->service()->isWritable());
    }
}
