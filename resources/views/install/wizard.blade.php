@extends('layouts.base')
@section('title', 'Instalasi')
@section('body')
<div class="wizard">
    <aside>
        <div class="d-flex align-items-center gap-2 mb-3"><img src="/icons/icon.svg" width="36" height="36" alt=""><b>SMART ATTENDANCE AI</b></div>
        <ol>@foreach ($steps as $n => $s)<li @class(['done' => $n < $step, 'now' => $n === $step]) @if ($n === $step) aria-current="step" @endif><b>{!! $n < $step ? '<i class="bi bi-check-lg"></i>' : $n !!}</b><span>{{ $s }}</span></li>@endforeach</ol>
    </aside>
    <section class="panel">
        <x-flash />
        <form method="post" action="{{ route('install.store', $step) }}">@csrf
        @switch($step)
            @case(1)
                <h1>Selamat datang</h1>
                <p>Wizard ini menyiapkan database, identitas institusi, lisensi, dan akun Super Admin. Siapkan nama pengguna dan kata sandi MySQL (bawaan XAMPP: <code>root</code> tanpa kata sandi) serta license key bila Anda memilikinya.</p>
                <p class="text-muted-2">Tanpa license key, aplikasi berjalan penuh selama masa trial {{ config('attendance.license.trial_days') }} hari kalender sejak tahap Lisensi selesai.</p>
                @break
            @case(2)
                <h1>Pemeriksaan sistem</h1>
                <table class="table my-3"><tbody>@foreach ($requirements as $r)<tr><td>{{ $r['label'] }}</td><td><span class="tag {{ $r['ok'] ? 'ok' : ($r['required'] ? 'bad' : 'warn') }}">{{ $r['ok'] ? 'Siap' : ($r['required'] ? 'Belum' : 'Disarankan') }}</span></td><td class="text-muted-2">{{ $r['detail'] }}</td></tr>@endforeach</tbody></table>
                @break
            @case(3)
                <h1>Konfigurasi database</h1>
                <p class="text-muted-2">Database dibuat otomatis bila belum ada dan pengguna memiliki izin.</p>
                <div class="form-grid my-3">
                    <x-field name="host" label="Host" :value="config('database.connections.mysql.host')" required /><x-field name="port" type="number" label="Port" :value="config('database.connections.mysql.port')" required />
                    <x-field name="database" label="Nama database" :value="config('database.connections.mysql.database')" required /><x-field name="username" label="Nama pengguna" :value="config('database.connections.mysql.username')" required />
                    <x-field name="password" type="password" label="Kata sandi" help="Kosongkan bila tidak ada." autocomplete="off" />
                </div>
                @break
            @case(4)
                <h1>Migrasi database</h1>
                <p>Koneksi berhasil. Tahap ini membuat seluruh tabel dan mengisi data acuan: peran, hak akses, jenis cuti, alur persetujuan, dan jadwal awal. Prosesnya sampai satu menit.</p>
                @break
            @case(5)
                <h1>Identitas institusi</h1>
                <div class="form-grid my-3">
                    <x-field name="name" label="Nama institusi" :value="$institution?->name" required wide /><x-field name="address" type="textarea" label="Alamat" :value="$institution?->address" />
                    <x-field name="city" label="Kota" :value="$institution?->city" /><x-field name="phone" label="Nomor telepon" :value="$institution?->phone" /><x-field name="email" type="email" label="Email" :value="$institution?->email" />
                </div>
                @break
            @case(6)
                <h1>Lisensi</h1>
                <p>Masukkan license key untuk versi penuh, atau kosongkan untuk trial {{ config('attendance.license.trial_days') }} hari. Key dapat dimasukkan kapan saja setelah instalasi.</p>
                <div class="my-3"><x-field name="license_key" type="password" label="License key" autocomplete="off" /></div>
                @break
            @case(7)
                <h1>Akun Super Admin</h1>
                <div class="form-grid my-3">
                    <x-field name="name" label="Nama administrator" required /><x-field name="email" type="email" label="Email administrator" required /><x-field name="username" label="Username" required help="Huruf, angka, tanda hubung, dan garis bawah." />
                    <x-field name="password" type="password" label="Kata sandi" required help="Minimal 10 karakter, memuat huruf dan angka." autocomplete="new-password" /><x-field name="password_confirmation" type="password" label="Ulangi kata sandi" required autocomplete="new-password" />
                </div>
                @break
        @endswitch
            <div class="d-flex gap-2 mt-4">@if ($step > 1)<a class="btn btn-line" href="{{ route('install.show', $step - 1) }}">Kembali</a>@endif<button class="btn btn-primary ms-auto">{{ [1 => 'Mulai', 2 => 'Lanjutkan', 3 => 'Uji dan simpan', 4 => 'Jalankan migrasi', 5 => 'Simpan', 6 => 'Lanjutkan', 7 => 'Selesaikan instalasi'][$step] }}</button></div>
        </form>
    </section>
</div>
@endsection
