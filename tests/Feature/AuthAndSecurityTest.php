<?php

namespace Tests\Feature;

use App\Http\Controllers\AuthController;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\SettingStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthAndSecurityTest extends TestCase
{
    public function test_login_logout_and_audit(): void
    {
        $u = $this->employee()->user;
        $this->get('/dashboard')->assertRedirect('/login');
        $this->post('/login', ['login' => $u->username, 'password' => 'salah'])->assertSessionHasErrors('login');
        $this->assertGuest();
        $this->post('/login', ['login' => $u->email, 'password' => 'KataSandi12345'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertEquals(1, AuditLog::where('event', 'auth.failed')->count());
        $this->assertEquals(1, AuditLog::where('event', 'auth.login')->count());
        $this->assertEquals(1, AuditLog::where('event', 'auth.logout')->count());
    }

    public function test_inactive_account_and_rate_limit(): void
    {
        $u = $this->user('pegawai');
        $u->update(['is_active' => false]);
        $this->post('/login', ['login' => $u->username, 'password' => 'KataSandi12345'])->assertSessionHasErrors('login');
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/login', ['login' => 'seseorang', 'password' => 'x'])->assertJsonPath('errors.login.0', 'Nama pengguna atau kata sandi salah.');
        }
        $this->assertStringContainsString('Terlalu banyak percobaan', $this->postJson('/login', ['login' => 'seseorang', 'password' => 'x'])->json('errors.login.0'));
    }

    public function test_temporary_password_must_be_changed(): void
    {
        $u = $this->employee()->user;
        $u->update(['must_change_password' => true]);
        $this->actingAs($u)->get('/dashboard')->assertRedirect('/profile/security');
        $this->put('/profile/password', ['current_password' => 'KataSandi12345', 'password' => 'SandiBaru98765', 'password_confirmation' => 'SandiBaru98765'])->assertRedirect('/dashboard');
        $this->assertTrue(Hash::check('SandiBaru98765', $u->fresh()->password));
        $this->get('/dashboard')->assertOk();
    }

    public function test_two_factor_login_and_code_reuse(): void
    {
        $g = new Google2FA;
        $secret = $g->generateSecretKey();
        $u = $this->user('super-admin');
        $u->update(['two_factor_secret' => $secret, 'two_factor_enabled_at' => now(), 'two_factor_recovery_codes' => [Hash::make('ABCDE-12345')]]);
        $this->travelBack();
        $this->post('/login', ['login' => $u->username, 'password' => 'KataSandi12345'])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->post('/two-factor', ['code' => '000000'])->assertSessionHasErrors('code');
        $code = $g->getCurrentOtp($secret);
        $this->post('/two-factor', ['code' => $code])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($u);
        $this->assertFalse(AuthController::checkCode($u->fresh(), $code), 'Kode TOTP tidak boleh dipakai dua kali');
        $this->assertTrue(AuthController::checkCode($u->fresh(), 'abcde-12345'));
        $this->assertFalse(AuthController::checkCode($u->fresh(), 'ABCDE-12345'), 'Kode pemulihan hanya sekali pakai');
    }

    public function test_admin_can_be_forced_to_enable_two_factor(): void
    {
        app(SettingStore::class)->put('security.require_2fa_admin', true);
        $this->actingAs($this->user('super-admin'))->get('/dashboard')->assertRedirect('/profile/security');
        $this->actingAs($this->employee()->user)->get('/dashboard')->assertOk();
    }

    public function test_authorization_per_role(): void
    {
        $admin = ['/users', '/roles', '/settings/security', '/license', '/backup', '/health', '/settings/institution'];
        $hr = ['/employees/create', '/geofences', '/shifts', '/monitor/pending', '/master/schedules'];
        foreach (['pegawai', 'pimpinan', 'auditor'] as $role) {
            $this->actingAs($this->employee($role)->user);
            foreach ([...$admin, ...$hr] as $url) {
                $this->get($url)->assertForbidden();
            }
        }
        $this->actingAs($this->employee('admin-kepegawaian')->user);
        foreach ($admin as $url) {
            $this->get($url)->assertForbidden();
        }
        foreach ($hr as $url) {
            $this->get($url)->assertOk();
        }
        $this->fakeAi();
        $this->actingAs($this->user('super-admin'));
        foreach ([...$admin, ...$hr] as $url) {
            $this->get($url)->assertOk();
        }
        $this->actingAs($this->user('auditor'))->get('/audit')->assertOk();
        $this->actingAs($this->user('auditor'))->post('/monitor/close', ['date' => '2026-03-02'])->assertForbidden();
    }

    public function test_dynamic_role_and_privilege_escalation_guard(): void
    {
        $this->actingAs($this->user('super-admin'))->post('/roles', ['label' => 'Operator Lokasi', 'permissions' => ['locations.manage']])->assertRedirect('/roles');
        $this->assertTrue(Role::findByName('operator-lokasi')->hasPermissionTo('locations.manage'));
        $this->actingAs($this->user('operator-lokasi'))->get('/geofences')->assertOk();
        $this->get('/users')->assertForbidden();

        // Admin kepegawaian tidak dapat menciptakan Super Admin.
        $this->actingAs($this->user('admin-kepegawaian'))->post('/employees', ['employee_number' => 'X1', 'name' => 'Penyusup', 'email' => 'x@example.org', 'username' => 'penyusup', 'role' => 'super-admin', 'is_active' => 1])->assertSessionHasErrors('role');
        $this->assertDatabaseMissing('users', ['username' => 'penyusup']);
    }

    public function test_last_super_admin_is_protected(): void
    {
        $u = $this->user('super-admin');
        $this->actingAs($u)->put("/users/{$u->id}", ['name' => 'A', 'username' => $u->username, 'email' => $u->email, 'is_active' => 1, 'roles' => ['pegawai']])->assertSessionHas('error');
        $this->assertTrue($u->fresh()->hasRole('super-admin'));
    }

    public function test_security_headers_xss_and_disguised_upload(): void
    {
        Storage::fake('local');
        $res = $this->get('/login');
        $this->assertStringContainsString("script-src 'self'", $res->headers->get('Content-Security-Policy'));
        $res->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');

        $e = $this->employee('pegawai', ['name' => '<script>alert(1)</script>']);
        $this->actingAs($e->user)->get('/dashboard')->assertOk()->assertDontSee('<script>alert(1)</script>', false);

        file_put_contents($tmp = tempnam(sys_get_temp_dir(), 'up'), '<?php system($_GET["c"]);');
        $php = new UploadedFile($tmp, 'surat.pdf', 'application/pdf', null, true); // jenis dari klien tidak dipercaya
        $this->post('/requests/permission', ['kind' => 'pribadi', 'start_date' => '2026-03-10', 'end_date' => '2026-03-10', 'reason' => 'Urusan keluarga', 'document' => $php])->assertSessionHasErrors('document');
    }

    public function test_api_token_flow_and_scope(): void
    {
        $e = $this->employee();
        $other = $this->employee();
        $token = $this->postJson('/api/v1/login', ['login' => $e->user->username, 'password' => 'KataSandi12345', 'device_name' => 'uji'])->assertOk()->json('token');
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $h = ['Authorization' => "Bearer $token"];
        $this->getJson('/api/v1/me', $h)->assertOk()->assertJsonPath('employee.number', $e->employee_number);
        $this->getJson('/api/v1/employees', $h)->assertForbidden();
        $this->getJson('/api/v1/me/today', $h)->assertOk()->assertJsonPath('schedule.kind', 'work');
        $this->app['auth']->forgetGuards();
        $u = User::find($other->user_id);
        $u->update(['is_active' => false]);
        $this->postJson('/api/v1/login', ['login' => $u->username, 'password' => 'KataSandi12345', 'device_name' => 'uji'])->assertUnprocessable();
    }

    public function test_audit_log_redacts_and_is_append_only(): void
    {
        $this->actingAs($this->user('super-admin'));
        $e = $this->employee('pegawai', ['nik' => '1234567890123456']);
        $e->user->update(['password' => 'RahasiaBaru12345']);
        $text = AuditLog::all()->toJson();
        $this->assertStringNotContainsString('1234567890123456', $text);
        $this->assertStringNotContainsString('RahasiaBaru12345', $text);
        $this->assertStringContainsString('[disamarkan]', $text);
        $this->assertStringNotContainsString('1234567890123456', (string) \DB::table('employees')->where('id', $e->id)->value('nik'));
        $row = AuditLog::first();
        $this->assertFalse($row->update(['event' => 'diubah']));
        $this->assertFalse($row->delete());
    }
}
