<?php

namespace App\Http\Controllers;

use App\Models\PushSubscription;
use App\Services\AuditLogger;
use App\Services\Employee\EmployeeService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use PragmaRX\Google2FA\Google2FA;

class ProfileController extends Controller
{
    public function security(Request $request)
    {
        $secret = session('2fa_setup');
        $qr = null;
        if ($secret) {
            $uri = (new Google2FA)->getQRCodeUrl(institution()->app_name, $request->user()->username, $secret);
            $qr = (new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd)))->writeString($uri);
        }

        return view('profile.security', ['user' => $request->user(), 'secret' => $secret, 'qr' => $qr, 'recovery' => session('recovery_codes')]);
    }

    public function password(Request $request)
    {
        $data = $request->validate(['current_password' => 'required|current_password', 'password' => ['required', 'confirmed', 'different:current_password', Password::min(10)->letters()->numbers()]]);
        $user = $request->user();
        $user->update(['password' => $data['password'], 'must_change_password' => false]);
        $user->tokens()->delete();
        Auth::logoutOtherDevices($data['password']);
        $request->session()->regenerate();
        AuditLogger::log('user.password_changed', $user);

        return redirect()->route('dashboard')->with('success', 'Kata sandi diperbarui. Perangkat lain telah dikeluarkan.');
    }

    public function startTwoFactor(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password']);
        abort_if($request->user()->hasTwoFactor(), 409);
        session(['2fa_setup' => (new Google2FA)->generateSecretKey(32)]);

        return redirect()->route('profile.security')->withFragment('dua-faktor');
    }

    public function confirmTwoFactor(Request $request)
    {
        $secret = session('2fa_setup') ?? abort(409);
        $code = $request->validate(['code' => 'required|digits:6'])['code'];
        if (! (new Google2FA)->verifyKey($secret, $code)) {
            return back()->withErrors(['code' => 'Kode tidak cocok. Pastikan jam ponsel Anda tepat.']);
        }
        $codes = array_map(fn () => strtoupper(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $request->user()->update(['two_factor_secret' => $secret, 'two_factor_enabled_at' => now(), 'two_factor_recovery_codes' => array_map(fn ($c) => Hash::make($c), $codes)]);
        session()->forget('2fa_setup');
        AuditLogger::log('user.2fa_enabled', $request->user());

        return redirect()->route('profile.security')->with('recovery_codes', $codes);
    }

    public function disableTwoFactor(Request $request)
    {
        $request->validate(['current_password' => 'required|current_password']);
        $request->user()->update(['two_factor_secret' => null, 'two_factor_enabled_at' => null, 'two_factor_recovery_codes' => null]);
        AuditLogger::log('user.2fa_disabled', $request->user());

        return back()->with('success', 'Autentikasi dua faktor dinonaktifkan.');
    }

    public function photo(Request $request, EmployeeService $service)
    {
        $file = $request->validate(['photo' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048|dimensions:max_width=4000,max_height=4000'])['photo'];
        $service->savePhoto($request->user()->employee ?? abort(404), $file);

        return back()->with('success', 'Foto profil diperbarui.');
    }

    public function push(Request $request)
    {
        $d = $request->validate(['endpoint' => 'required|url:https|max:1000', 'keys.p256dh' => 'required|string|max:255', 'keys.auth' => 'required|string|max:255']);
        PushSubscription::updateOrCreate(['endpoint_hash' => hash('sha256', $d['endpoint'])], ['user_id' => $request->user()->id, 'endpoint' => $d['endpoint'], 'public_key' => $d['keys']['p256dh'], 'auth_token' => $d['keys']['auth']]);

        return response()->json(['ok' => true]);
    }
}
