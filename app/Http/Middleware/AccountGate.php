<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Akun nonaktif dikeluarkan; kata sandi sementara harus diganti; 2FA diwajibkan bila kebijakan menghendaki. */
class AccountGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }
        if (! $user->is_active) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Akun tidak aktif.'], 403);
            }
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login')->withErrors(['login' => 'Akun Anda tidak aktif. Hubungi admin kepegawaian.']);
        }
        if ($request->is('api/*') || $request->routeIs('profile.*', 'logout')) {
            return $next($request);
        }
        $issue = $user->must_change_password ? 'Ganti kata sandi sementara Anda sebelum melanjutkan.'
            : ($user->requiresTwoFactor() && ! $user->hasTwoFactor() ? 'Kebijakan keamanan mewajibkan autentikasi dua faktor untuk akun Anda. Aktifkan sekarang.' : null);
        if ($issue) {
            return $request->expectsJson() ? response()->json(['message' => $issue], 403) : redirect()->route('profile.security')->with('warning', $issue);
        }

        return $next($request);
    }
}
