<?php

namespace Tests\Feature;

use App\Models\License;
use App\Models\User;
use App\Services\System\EnvFile;
use Dotenv\Dotenv;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class InstallTest extends TestCase
{
    public function test_wizard_is_the_only_page_before_installation_and_closed_after(): void
    {
        $this->get('/install')->assertRedirect('/login');
        config(['attendance.installed' => false]);
        $this->get('/dashboard')->assertRedirect('/install');
        $this->get('/install')->assertOk()->assertSee('Selamat datang');
        $this->get('/install/7')->assertRedirect('/install/1'); // tahap tidak dapat dilompati
    }

    public function test_wizard_completes_with_trial_when_key_is_empty(): void
    {
        $lock = storage_path('framework/testing/installed.lock');
        File::ensureDirectoryExists(dirname($lock));
        File::delete($lock);
        config(['attendance.installed' => null, 'attendance.install_lock' => $lock]);
        License::query()->delete(); // keadaan sebelum tahap lisensi
        app()->forgetScopedInstances();
        $this->withSession(['install_step' => 5])->post('/install/5', ['name' => 'Rumah Sakit Uji'])->assertRedirect('/install/6');
        $this->post('/install/6', ['license_key' => 'ngawur'])->assertSessionHasErrors('license_key');
        $this->post('/install/6', ['license_key' => ''])->assertRedirect('/install/7');
        $this->post('/install/7', ['name' => 'Admin', 'email' => 'a@example.org', 'username' => 'admin', 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');
        $this->post('/install/7', ['name' => 'Admin', 'email' => 'a@example.org', 'username' => 'admin', 'password' => 'SandiAdmin12345', 'password_confirmation' => 'SandiAdmin12345'])->assertRedirect('/login');
        $this->assertTrue(User::firstWhere('username', 'admin')->hasRole('super-admin'));
        $this->assertDatabaseHas('institutions', ['name' => 'Rumah Sakit Uji']);
        $this->assertDatabaseHas('licenses', ['mode' => 'trial']);
        $this->get('/install')->assertRedirect('/login');
        File::delete($lock);
    }

    public function test_env_writer_preserves_special_characters(): void
    {
        $f = storage_path('framework/testing/env-uji');
        File::put($f, "A=1\n# KOMENTAR\nB=lama\n");
        EnvFile::write(['B' => 'pa$$ "w\'ord\\ #1', 'C' => '$2y$12$abc'], $f);
        $v = Dotenv::parse(File::get($f));
        $this->assertSame(['A' => '1', 'B' => 'pa$$ "w\'ord\\ #1', 'C' => '$2y$12$abc'], $v);
        File::delete($f);
    }
}
