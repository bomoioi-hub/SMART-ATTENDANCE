<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use PragmaRX\Google2FA\Google2FA;

class AuthController extends Controller
{
    public function create()
    {
        return view('auth.login');
    }

    public function store(Request $request)
    {
        $data = $request->validate(['login' => 'required|string|max:255', 'password' => 'required|string|max:255']);
        $user = self::attempt($data['login'], $data['password'], (string) $request->ip());
        if ($user->hasTwoFactor()) {
            $request->session()->put('2fa', ['id' => $user->id, 'remember' => $request->boolean('remember'), 'at' => time()]);

            return redirect()->route('two-factor');
        }

        return $this->enter($request, $user, $request->boolean('remember'));
    }

    /** Pemeriksaan kredensial bersama untuk web dan API, dengan pembatasan per akun dan per alamat IP. */
    public static function attempt(string $login, string $password, string $ip): User
    {
        $key = 'login:'.hash('sha256', mb_strtolower($login).'|'.$ip);
        $max = (int) setting('security.login_attempts');
        if (RateLimiter::tooManyAttempts($key, $max) || RateLimiter::tooManyAttempts('login-ip:'.$ip, $max * 10)) {
            throw ValidationException::withMessages(['login' => 'Terlalu banyak percobaan. Coba lagi dalam '.max(1, RateLimiter::availableIn($key)).' detik.']);
        }
        $user = User::where('username', $login)->orWhere('email', $login)->first();
        // Hash tetap diperiksa walau akun tidak ada supaya waktu respons tidak membocorkan keberadaan akun.
        $valid = Hash::check($password, $user?->password ?? '$2y$12$21OEQyAjII2EXRHeISTASeAvn.dVJ8KZ6MbfHfGUVmglsiplcsC96');
        if (! $user || ! $valid || ! $user->is_active) {
            RateLimiter::hit($key, 60);
            RateLimiter::hit('login-ip:'.$ip, 60);
            AuditLogger::log('auth.failed', $user, [], [], null, 'Percobaan masuk gagal');
            throw ValidationException::withMessages(['login' => $user && $valid ? 'Akun Anda tidak aktif. Hubungi admin kepegawaian.' : 'Nama pengguna atau kata sandi salah.']);
        }
        RateLimiter::clear($key);

        return $user;
    }

    public function challenge(Request $request)
    {
        return $this->pending($request) ? view('auth.two-factor') : redirect()->route('login');
    }

    public function verify(Request $request)
    {
        $user = $this->pending($request) ?? abort(redirect()->route('login'));
        $code = preg_replace('/\s+/', '', (string) $request->validate(['code' => 'required|string|max:30'])['code']);
        if (! self::checkCode($user, $code)) {
            throw ValidationException::withMessages(['code' => 'Kode tidak cocok atau sudah kedaluwarsa.']);
        }
        $remember = $request->session()->pull('2fa')['remember'];

        return $this->enter($request, $user, $remember);
    }

    /** Kode TOTP (tidak dapat dipakai dua kali) atau kode pemulihan sekali pakai. */
    public static function checkCode(User $user, string $code): bool
    {
        if (preg_match('/^\d{6}$/', $code)) {
            $key = "2fa-last:{$user->id}";
            $stamp = (new Google2FA)->verifyKeyNewer($user->two_factor_secret, $code, (int) cache($key, 0));
            if ($stamp !== false) {
                cache([$key => $stamp === true ? (int) floor(time() / 30) : $stamp], 300);

                return true;
            }

            return false;
        }
        $codes = $user->two_factor_recovery_codes ?? [];
        foreach ($codes as $i => $hash) {
            if (Hash::check(strtoupper($code), $hash)) {
                unset($codes[$i]);
                $user->update(['two_factor_recovery_codes' => array_values($codes)]);

                return true;
            }
        }

        return false;
    }

    public function destroy(Request $request)
    {
        AuditLogger::log('auth.logout', $request->user());
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }

    private function enter(Request $request, User $user, bool $remember)
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();
        $user->update(['last_login_at' => now(), 'last_login_ip' => $request->ip()]);
        AuditLogger::log('auth.login', $user);

        return redirect()->intended(route('dashboard'));
    }

    private function pending(Request $request): ?User
    {
        $p = $request->session()->get('2fa');

        return $p && time() - $p['at'] < 600 ? User::find($p['id']) : null;
    }
}
