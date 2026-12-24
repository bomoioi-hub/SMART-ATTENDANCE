<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\AuthController as WebAuth;
use App\Http\Controllers\Controller;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function login(Request $request)
    {
        abort_unless(setting('security.api_enabled'), 403, 'REST API dinonaktifkan.');
        $d = $request->validate(['login' => 'required|string|max:255', 'password' => 'required|string|max:255', 'device_name' => 'required|string|max:100', 'code' => 'nullable|string|max:30']);
        $user = WebAuth::attempt($d['login'], $d['password'], (string) $request->ip());
        if ($user->hasTwoFactor() && ! (filled($d['code'] ?? null) && WebAuth::checkCode($user, $d['code']))) {
            throw ValidationException::withMessages(['code' => 'Kode autentikasi dua faktor diperlukan atau tidak cocok.']);
        }
        abort_if($user->must_change_password, 403, 'Ganti kata sandi sementara melalui aplikasi web lebih dulu.');
        AuditLogger::log('auth.api_login', $user, [], ['device' => $d['device_name']]);

        return response()->json(['token' => $user->createToken($d['device_name'], ['*'], now()->addDays(30))->plainTextToken, 'expires_in_days' => 30]);
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json(['message' => 'Token dicabut.']);
    }
}
