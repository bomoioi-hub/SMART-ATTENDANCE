<?php

namespace App\Http\Middleware;

use App\Services\System\Installer;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sebelum terpasang semua halaman menuju wizard; sesudahnya wizard tertutup permanen. */
class EnsureInstalled
{
    public function handle(Request $request, Closure $next): Response
    {
        $setup = $request->is('install', 'install/*');
        if (! Installer::isInstalled()) {
            if ($request->is('api/*')) {
                return response()->json(['message' => 'Aplikasi belum dipasang.'], 503);
            }

            return $setup ? $next($request) : redirect('/install');
        }

        return $setup ? redirect('/login') : $next($request);
    }
}
