<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/** Pengenal perangkat acak dalam cookie HttpOnly; dipakai pengikatan perangkat, tanpa sidik jari browser. */
class DeviceCookie
{
    public function handle(Request $request, Closure $next): Response
    {
        if (strlen((string) $request->cookie('sa_device')) < 32) {
            $id = Str::random(48);
            $request->cookies->set('sa_device', $id);
            Cookie::queue(Cookie::make('sa_device', $id, 60 * 24 * 730, null, null, $request->isSecure(), true, false, 'lax'));
        }

        return $next($request);
    }
}
