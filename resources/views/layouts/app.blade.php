@extends('layouts.base')
@php
    $u = auth()->user();
    $inbox = $u->can('team.approve') || $u->can('requests.manage') || $u->hasRole('admin-kepegawaian') ? app(\App\Services\Approval\ApprovalEngine::class)->inbox($u)->count() : 0;
    $verify = $u->can('attendance.validate') ? \App\Models\AttendanceEvent::where('status', 'pending')->count() : 0;
    $emp = $u->employee;
    $menu = [
        '' => [['Dasbor', 'speedometer2', route('dashboard'), 'dashboard', true]],
        'Absensi saya' => $emp ? [
            ['Absen sekarang', 'camera-video', route('attendance.live'), 'attendance.live', $u->can('attendance.self')],
            ['Riwayat absensi', 'calendar3', route('attendance.history'), 'attendance.history', $u->can('attendance.self')],
            ['Pengajuan saya', 'file-earmark-text', route('requests.index'), request('scope') === 'all' ? '-' : 'requests.*', $u->can('requests.self')],
            ['Registrasi wajah', 'person-bounding-box', route('face'), 'face', $u->can('attendance.self')],
        ] : [],
        'Kehadiran' => [
            ['Pemantauan harian', 'clipboard2-check', route('monitor.index'), ['monitor.index', 'monitor.show'], $u->can('attendance.monitor') || $u->can('team.view')],
            ['Peta absensi', 'map', route('monitor.map'), 'monitor.map', $u->can('attendance.monitor') || $u->can('team.view')],
            ['Verifikasi manual', 'shield-exclamation', route('monitor.pending'), 'monitor.pending', $u->can('attendance.validate'), $verify],
            ['Persetujuan', 'check2-square', route('approvals.index'), 'approvals.*', $u->can('team.approve') || $u->can('requests.manage') || $inbox, $inbox],
            ['Semua pengajuan', 'inboxes', route('requests.index', ['scope' => 'all']), request('scope') === 'all' ? 'requests.*' : '-', $u->can('requests.manage')],
            ['Anomali', 'exclamation-triangle', route('anomalies.index'), 'anomalies.*', $u->can('anomalies.view')],
        ],
        'Pegawai' => [
            ['Data pegawai', 'people', route('employees.index'), 'employees.*', $u->can('employees.view_all') || $u->can('team.view')],
            ['Struktur organisasi', 'diagram-3', route('organization'), 'organization', $u->can('employees.view_all') || $u->can('team.view')],
            ['Unit kerja', 'building', route('master.index', 'units'), 'master:units,departments', $u->can('master.manage')],
            ['Jabatan', 'award', route('master.index', 'positions'), 'master:positions,employee-types', $u->can('master.manage')],
        ],
        'Lokasi dan jadwal' => [
            ['Area GPS', 'bounding-box', route('geofences.index'), 'geofences.*', $u->can('locations.manage')],
            ['Lokasi kerja', 'geo-alt', route('master.index', 'locations'), 'master:locations', $u->can('locations.manage')],
            ['Jadwal kerja', 'calendar-week', route('master.index', 'schedules'), 'master:schedules', $u->can('schedules.manage')],
            ['Penugasan shift', 'arrow-repeat', route('shifts.index'), ['shifts.*', 'master:shifts'], $u->can('schedules.manage')],
            ['Hari libur', 'calendar-x', route('master.index', 'holidays'), 'master:holidays', $u->can('schedules.manage')],
        ],
        'Analisis' => [
            ['Analitik AI', 'graph-up-arrow', route('analytics.index'), 'analytics.*', $u->can('analytics.view')],
            ['Laporan', 'file-bar-graph', route('reports.index'), 'reports.*', $u->can('reports.view')],
            ['Remunerasi', 'cash-stack', route('remuneration.index'), ['remuneration.*', 'master:remuneration-rules'], $u->can('remuneration.view')],
        ],
        'Kebijakan' => [
            ['Alur persetujuan', 'signpost-split', route('workflows.index'), ['workflows.*', 'master:leave-types'], $u->can('workflows.manage')],
            ['Delegasi', 'person-lines-fill', route('delegations.index'), 'delegations.*', $u->can('team.approve') || $u->can('workflows.manage')],
            ['Penilaian disiplin', 'sliders', route('master.index', 'scoring'), 'master:scoring', $u->can('settings.attendance')],
        ],
        'Sistem' => [
            ['Pengguna', 'person-gear', route('users.index'), 'users.*', $u->can('users.manage')],
            ['Peran dan hak akses', 'key', route('roles.index'), 'roles.*', $u->can('roles.manage')],
            ['Identitas institusi', 'bank', route('settings.institution'), 'settings.institution', $u->can('settings.institution')],
            ['Pengaturan', 'gear', route('settings.edit', 'attendance'), 'settings.edit', $u->can('settings.attendance')],
            ['Lisensi', 'patch-check', route('license.index'), 'license.*', $u->can('license.manage')],
            ['Backup', 'database-down', route('backup.index'), 'backup.*', $u->can('backup.manage')],
            ['Permintaan data pribadi', 'incognito', route('privacy.requests'), 'privacy.requests', $u->can('privacy.manage')],
            ['Audit log', 'journal-text', route('audit'), ['audit', 'audit.show'], $u->can('audit.view')],
            ['Kesehatan sistem', 'heart-pulse', route('health'), 'health', $u->can('system.health')],
        ],
    ];
    $isOn = function ($patterns) {
        foreach ((array) $patterns as $p) {
            if (str_starts_with($p, 'master:') ? request()->routeIs('master.*') && in_array(request()->route('resource'), explode(',', substr($p, 7)), true) : request()->routeIs($p)) {
                return true;
            }
        }
        return false;
    };
    $license = app(\App\Services\License\LicenseService::class);
    $warning = $license->warning();
@endphp
@section('body')
<div class="shell">
    <aside class="side" aria-label="Menu utama">
        <a class="brand" href="{{ route('dashboard') }}">
            <img src="{{ route('brand', 'app') }}?v={{ $inst->updated_at?->timestamp }}" alt="">
            <span><b>{{ $inst->app_name }}</b><small>{{ $inst->name }}</small></span>
        </a>
        <nav>
            @foreach ($menu as $group => $items)
                @php $items = array_filter($items, fn ($i) => $i[4]); @endphp
                @if ($items)
                    @if ($group)<p>{{ $group }}</p>@endif
                    @foreach ($items as $i)
                        <a href="{{ $i[2] }}" @class(['on' => $on = $isOn($i[3])]) @if ($on) aria-current="page" @endif><i class="bi bi-{{ $i[1] }}" aria-hidden="true"></i>{{ $i[0] }}@if (! empty($i[5]))<span class="count num">{{ $i[5] }}</span>@endif</a>
                    @endforeach
                @endif
            @endforeach
        </nav>
    </aside>
    <div class="scrim"></div>
    <div class="d-flex flex-column min-w-0">
        <header class="top">
            <button class="icon-btn d-lg-none" data-menu aria-label="Buka menu"><i class="bi bi-list"></i></button>
            <span class="clock" data-clock title="Waktu server">{{ now()->format('H:i:s') }}</span>
            <span class="date">{{ now()->translatedFormat('l, j F Y') }}</span>
            <span class="ms-auto"></span>
            <button class="icon-btn" data-theme-toggle aria-label="Ganti mode terang atau gelap"><i class="bi bi-circle-half"></i></button>
            <div class="dropdown">
                <button class="icon-btn" data-bs-toggle="dropdown" data-bell="{{ route('notifications.feed') }}" aria-label="Notifikasi"><i class="bi bi-bell"></i><span class="dot" hidden></span></button>
                <div class="dropdown-menu dropdown-menu-end p-1" style="width:min(340px,92vw)">
                    <div data-bell-list></div>
                    <a class="dropdown-item text-center fw-semibold py-2" href="{{ route('notifications.index') }}">Lihat semua</a>
                </div>
            </div>
            <div class="dropdown">
                <button class="btn btn-line border-0 px-2" data-bs-toggle="dropdown"><x-avatar :e="$emp" :name="$u->name" /><span class="d-none d-md-inline">{{ \Illuminate\Support\Str::limit($u->name, 22) }}</span><i class="bi bi-chevron-down small"></i></button>
                <ul class="dropdown-menu dropdown-menu-end">
                    <li class="px-3 py-1 small text-muted-2">{{ $u->roleLabel() }}</li>
                    @if ($emp)<li><a class="dropdown-item" href="{{ route('employees.show', $emp) }}">Data kepegawaian</a></li>@endif
                    <li><a class="dropdown-item" href="{{ route('profile.security') }}">Akun dan keamanan</a></li>
                    <li><a class="dropdown-item" href="{{ route('privacy.index') }}">Privasi data</a></li>
                    <li><hr class="dropdown-divider"></li>
                    <li><form method="post" action="{{ route('logout') }}">@csrf<button class="dropdown-item">Keluar</button></form></li>
                </ul>
            </div>
        </header>
        <main class="flex-grow-1 w-100">
            @if ($warning)
                <div class="alert alert-{{ $license->isWritable() ? 'warning' : 'danger' }}" role="status"><i class="bi bi-patch-exclamation"></i><span>{{ $warning }}</span>@can('license.manage')<a class="ms-auto fw-semibold text-nowrap" href="{{ route('license.index') }}">Aktifkan lisensi</a>@endcan</div>
            @endif
            <x-flash />
            @yield('content')
        </main>
        <footer class="foot">{{ $inst->footer_text ?: $inst->name }}</footer>
    </div>
</div>
@endsection
