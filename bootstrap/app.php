<?php

use App\Http\Middleware\AccountGate;
use App\Http\Middleware\DeviceCookie;
use App\Http\Middleware\EnsureInstalled;
use App\Http\Middleware\LicenseReadOnly;
use App\Http\Middleware\SecurityHeaders;
use App\Services\Ai\AiException;
use App\Services\Attendance\AttendanceException;
use App\Services\Attendance\RejectedAttendance;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Spatie\Permission\Middleware\PermissionMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->web(prepend: [EnsureInstalled::class], append: [DeviceCookie::class, AccountGate::class, LicenseReadOnly::class]);
        $middleware->api(prepend: [EnsureInstalled::class], append: [AccountGate::class, LicenseReadOnly::class]);
        $middleware->alias(['permission' => PermissionMiddleware::class]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        $exceptions->dontReport([AttendanceException::class, AiException::class]);
        $exceptions->render(function (AttendanceException $e, Request $request) {
            $extra = $e instanceof RejectedAttendance ? ['receipt_url' => route('attendance.receipt', $e->event)] : [];

            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['code' => $e->reason, 'message' => $e->getMessage()] + $extra, $e->status)
                : back()->with('error', $e->getMessage());
        });
        $exceptions->render(function (AiException $e, Request $request) {
            $timeout = $e->reason === 'timeout';

            return $request->expectsJson() || $request->is('api/*')
                ? response()->json(['code' => $timeout ? 'verification_timeout' : $e->reason, 'message' => $e->getMessage(), 'outage' => $e->isOutage()], $e->isOutage() ? 503 : 422)
                : back()->with('error', $e->getMessage());
        });
    })->create();
