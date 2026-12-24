<?php

namespace App\Http\Middleware;

use App\Services\License\LicenseService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Setelah trial berakhir, semua perubahan data ditolak. Melihat dan mengekspor tetap diizinkan. */
class LicenseReadOnly
{
    private const ALWAYS = ['install/*', 'login', 'logout', 'two-factor*', 'license*', 'profile/*', 'notifications/*', 'backup', 'api/v1/login', 'api/v1/logout', 'privacy/*'];

    public function __construct(private readonly LicenseService $license) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->license->heartbeat();
        if ($request->isMethodSafe() || $request->is(...self::ALWAYS) || $this->license->isWritable()) {
            return $next($request);
        }
        $message = $this->license->warning() ?? 'Aplikasi berada dalam mode baca-saja.';

        return $request->expectsJson() ? response()->json(['code' => 'license', 'message' => $message], 423) : back()->with('error', $message);
    }
}
