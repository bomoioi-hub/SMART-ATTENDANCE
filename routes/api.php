<?php

// Parameter ketiga throttle adalah awalan kunci; tanpa itu semua rute memakai penghitung yang sama per pengguna.
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\AttendanceController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1,api1');

    Route::middleware(['auth:sanctum', 'throttle:300,1,api2'])->group(function () {
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::get('/me', [MeController::class, 'show']);
        Route::get('/me/today', [MeController::class, 'today']);
        Route::get('/me/attendance', [MeController::class, 'attendance']);
        Route::get('/me/requests', [MeController::class, 'requests']);
        Route::get('/employees', [AdminController::class, 'employees']);
        Route::get('/attendance', [AdminController::class, 'attendance']);

        Route::middleware('permission:attendance.self')->controller(AttendanceController::class)->group(function () {
            Route::post('/verification', 'start')->middleware('throttle:12,1,api3');
            Route::post('/verification/{uuid}/frames', 'frames')->whereUuid('uuid');
            Route::post('/verification/{uuid}/complete', 'complete')->whereUuid('uuid')->middleware('throttle:12,1,api4');
        });
    });
});
