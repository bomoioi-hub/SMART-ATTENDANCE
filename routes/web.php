<?php

// Parameter ketiga throttle adalah awalan kunci; tanpa itu semua rute memakai penghitung yang sama per pengguna.
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\AnomalyController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AttendanceController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BackupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\GeofenceController;
use App\Http\Controllers\InstallController;
use App\Http\Controllers\LicenseController;
use App\Http\Controllers\MasterController;
use App\Http\Controllers\MonitorController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OrganizationController;
use App\Http\Controllers\PrivacyController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RemunerationController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RequestController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\ShiftController;
use App\Http\Controllers\SystemController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::controller(InstallController::class)->prefix('install')->name('install.')->group(function () {
    Route::get('/{step?}', 'show')->whereNumber('step')->name('show');
    Route::post('/{step}', 'store')->whereNumber('step')->middleware('throttle:30,1,web1')->name('store');
});

// Berkas identitas dan PWA (publik)
Route::controller(FileController::class)->group(function () {
    Route::get('/manifest.webmanifest', 'manifest')->name('manifest');
    Route::get('/brand/{kind}', 'brand')->whereIn('kind', ['app', 'institution', 'favicon'])->name('brand');
    Route::view('/offline', 'offline')->name('offline');
});

Route::controller(AuthController::class)->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', 'create')->name('login');
        Route::post('/login', 'store')->name('login.store');
        Route::get('/two-factor', 'challenge')->name('two-factor');
        Route::post('/two-factor', 'verify')->middleware('throttle:6,1,web2')->name('two-factor.verify');
    });
    Route::post('/logout', 'destroy')->middleware('auth')->name('logout');
});

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/live', [DashboardController::class, 'live'])->name('dashboard.live');

    Route::controller(ProfileController::class)->prefix('profile')->name('profile.')->group(function () {
        Route::get('/security', 'security')->name('security');
        Route::put('/password', 'password')->middleware('throttle:10,1,web3')->name('password');
        Route::post('/two-factor', 'startTwoFactor')->name('2fa.start');
        Route::post('/two-factor/confirm', 'confirmTwoFactor')->middleware('throttle:10,1,web4')->name('2fa.confirm');
        Route::delete('/two-factor', 'disableTwoFactor')->name('2fa.disable');
        Route::post('/photo', 'photo')->name('photo');
        Route::post('/push', 'push')->name('push');
    });
    Route::get('/photo/{employee}', [FileController::class, 'photo'])->name('photo');

    Route::controller(PrivacyController::class)->prefix('privacy')->name('privacy.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/consent', 'consent')->name('consent');
        Route::post('/withdraw', 'withdraw')->name('withdraw');
        Route::post('/requests', 'store')->middleware('throttle:10,60,web5')->name('store');
        Route::get('/requests', 'requests')->middleware('permission:privacy.manage')->name('requests');
        Route::put('/requests/{privacyRequest}', 'handle')->middleware('permission:privacy.manage')->name('handle');
    });

    Route::controller(NotificationController::class)->prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/feed', 'feed')->name('feed');
        Route::post('/read', 'readAll')->name('read-all');
        Route::get('/{id}/open', 'open')->name('open');
    });

    // Absensi pribadi
    Route::middleware('permission:attendance.self')->controller(AttendanceController::class)->group(function () {
        Route::get('/attendance/live', 'live')->name('attendance.live');
        Route::get('/attendance/history', 'history')->name('attendance.history');
        Route::get('/face', 'face')->name('face');
        Route::post('/attendance/manual', 'manual')->middleware('throttle:5,10,web6')->name('attendance.manual');
        Route::post('/verification', 'start')->middleware('throttle:12,1,web7')->name('verification.start');
        Route::post('/verification/{uuid}/frames', 'frames')->whereUuid('uuid')->middleware('throttle:240,1,web8')->name('verification.frames');
        Route::post('/verification/{uuid}/complete', 'complete')->whereUuid('uuid')->middleware('throttle:12,1,web9')->name('verification.complete');
    });
    Route::get('/attendance/receipt/{event}', [AttendanceController::class, 'receipt'])->name('attendance.receipt');

    // Pengajuan
    Route::controller(RequestController::class)->prefix('requests')->name('requests.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/{type}/create', 'create')->middleware('permission:requests.self')->name('create');
        Route::post('/{type}', 'store')->middleware('permission:requests.self')->name('store');
        Route::get('/{type}/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{type}/{id}/submit', 'submit')->whereNumber('id')->name('submit');
        Route::post('/{type}/{id}/cancel', 'cancel')->whereNumber('id')->name('cancel');
        Route::get('/{type}/{id}/document', 'document')->whereNumber('id')->name('document');
    });
    Route::controller(ApprovalController::class)->group(function () {
        Route::get('/approvals', 'index')->name('approvals.index');
        Route::post('/approvals/{task}', 'decide')->name('approvals.decide');
        Route::get('/delegations', 'delegations')->middleware('permission:team.approve|workflows.manage')->name('delegations.index');
        Route::post('/delegations', 'storeDelegation')->middleware('permission:team.approve|workflows.manage')->name('delegations.store');
        Route::delete('/delegations/{delegation}', 'destroyDelegation')->middleware('permission:team.approve|workflows.manage')->name('delegations.destroy');
        Route::get('/workflows', 'workflows')->middleware('permission:workflows.manage')->name('workflows.index');
        Route::put('/workflows/{workflow}', 'updateWorkflow')->middleware('permission:workflows.manage')->name('workflows.update');
    });

    // Pegawai dan organisasi
    Route::controller(EmployeeController::class)->prefix('employees')->name('employees.')->group(function () {
        Route::middleware('permission:employees.manage')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{employee}/edit', 'edit')->name('edit');
            Route::put('/{employee}', 'update')->name('update');
            Route::delete('/{employee}', 'destroy')->name('destroy');
            Route::post('/{id}/restore', 'restore')->whereNumber('id')->name('restore');
            Route::post('/{employee}/password', 'resetPassword')->name('password');
            Route::post('/{employee}/acting', 'acting')->name('acting');
        });
        Route::middleware('permission:employees.import')->group(function () {
            Route::get('/import', 'importForm')->name('import');
            Route::post('/import', 'import')->name('import.store');
            Route::get('/import/template', 'template')->name('import.template');
            Route::get('/export', 'export')->name('export');
        });
        Route::post('/{employee}/face-reset', 'resetFace')->middleware('permission:employees.reset_face')->name('face-reset');
        Route::put('/{employee}/devices/{device}', 'device')->middleware('permission:employees.devices')->name('device');
        Route::get('/', 'index')->middleware('permission:employees.view_all|team.view')->name('index');
        Route::get('/options', 'options')->middleware('permission:employees.manage|workflows.manage|locations.manage|schedules.manage|team.approve|attendance.validate')->name('options');
        Route::get('/{employee}', 'show')->whereNumber('employee')->name('show');
    });
    Route::get('/organization', [OrganizationController::class, 'index'])->middleware('permission:employees.view_all|team.view')->name('organization');

    Route::controller(MasterController::class)->prefix('master/{resource}')->name('master.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/edit', 'edit')->whereNumber('id')->name('edit');
        Route::put('/{id}', 'update')->whereNumber('id')->name('update');
        Route::delete('/{id}', 'destroy')->whereNumber('id')->name('destroy');
    });

    Route::middleware('permission:locations.manage')->controller(GeofenceController::class)->prefix('geofences')->name('geofences.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{polygon}/edit', 'edit')->name('edit');
        Route::put('/{polygon}', 'update')->name('update');
        Route::delete('/{polygon}', 'destroy')->name('destroy');
        Route::post('/{polygon}/toggle', 'toggle')->name('toggle');
        Route::post('/{polygon}/test', 'test')->name('test');
    });
    Route::middleware('permission:schedules.manage')->controller(ShiftController::class)->prefix('shifts')->name('shifts.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/assign', 'assign')->name('assign');
        Route::put('/cell', 'cell')->name('cell');
    });

    // Pemantauan
    Route::controller(MonitorController::class)->prefix('monitor')->name('monitor.')->group(function () {
        Route::get('/', 'index')->middleware('permission:attendance.monitor|team.view')->name('index');
        Route::get('/map', 'map')->middleware('permission:attendance.monitor|team.view')->name('map');
        Route::get('/pending', 'pending')->middleware('permission:attendance.validate')->name('pending');
        Route::post('/events/{event}', 'review')->middleware('permission:attendance.validate')->name('review');
        Route::post('/manual', 'manual')->middleware('permission:attendance.validate')->name('manual');
        Route::post('/close', 'close')->middleware('permission:attendance.validate')->name('close');
        Route::get('/{record}', 'show')->whereNumber('record')->name('show');
    });
    Route::controller(AnomalyController::class)->prefix('anomalies')->name('anomalies.')->middleware('permission:anomalies.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/detect', 'detect')->middleware('permission:anomalies.review')->name('detect');
        Route::get('/{anomaly}', 'show')->name('show');
        Route::put('/{anomaly}', 'review')->middleware('permission:anomalies.review')->name('review');
    });
    Route::controller(AnalyticsController::class)->prefix('analytics')->name('analytics.')->middleware('permission:analytics.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/train', 'train')->middleware('permission:analytics.train')->name('train');
        Route::post('/predict', 'predict')->name('predict');
        Route::post('/clusters', 'clusters')->name('clusters');
    });

    // Laporan: pegawai biasa hanya dapat membuka rekap pribadinya
    Route::controller(ReportController::class)->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', 'index')->middleware('permission:reports.view')->name('index');
        Route::get('/personal', 'personal')->name('personal');
        Route::get('/{report}', 'show')->middleware('permission:reports.view')->name('show');
        Route::get('/{report}/export/{format}', 'export')->whereIn('format', ['pdf', 'xlsx', 'csv', 'print'])->middleware('permission:reports.view')->name('export');
    });
    Route::controller(RemunerationController::class)->prefix('remuneration')->name('remuneration.')->middleware('permission:remuneration.view')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/simulate', 'simulate')->middleware('permission:remuneration.manage')->name('simulate');
        Route::get('/{period}', 'show')->name('show');
        Route::post('/{period}/submit', 'submit')->middleware('permission:remuneration.manage')->name('submit');
        Route::post('/{period}/decide', 'decide')->middleware('permission:remuneration.approve')->name('decide');
    });

    // Sistem
    Route::resource('users', UserController::class)->except('show')->middleware('permission:users.manage');
    Route::resource('roles', RoleController::class)->except('show')->middleware('permission:roles.manage');
    Route::controller(SettingController::class)->prefix('settings')->name('settings.')->group(function () {
        Route::get('/institution', 'institution')->middleware('permission:settings.institution')->name('institution');
        Route::put('/institution', 'updateInstitution')->middleware('permission:settings.institution')->name('institution.update');
        Route::get('/{group}', 'edit')->name('edit');
        Route::put('/{group}', 'update')->name('update');
    });
    Route::controller(LicenseController::class)->prefix('license')->name('license.')->middleware('permission:license.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'activate')->middleware('throttle:5,1,web10')->name('activate');
    });
    Route::controller(BackupController::class)->prefix('backup')->name('backup.')->middleware('permission:backup.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:6,1,web11')->name('store');
        Route::get('/{backup}/download', 'download')->name('download');
        Route::post('/{backup}/restore', 'restore')->middleware('throttle:3,1,web12')->name('restore');
    });
    Route::get('/audit', [SystemController::class, 'audit'])->middleware('permission:audit.view')->name('audit');
    Route::get('/audit/{log}', [SystemController::class, 'auditShow'])->middleware('permission:audit.view')->name('audit.show');
    Route::get('/health', [SystemController::class, 'health'])->middleware('permission:system.health')->name('health');
});
