@extends('layouts.base')
@section('title', 'Masuk')
@section('body')
<div class="gate">
    <section class="form-side"><div>
        <div class="d-flex align-items-center gap-3 mb-4">
            <img src="{{ route('brand', 'app') }}?v={{ $inst->updated_at?->timestamp }}" width="46" height="46" style="object-fit:contain;border-radius:11px" alt="">
            <div><b class="d-block">{{ $inst->app_name }}</b><span class="text-muted-2 small">{{ $inst->name }}</span></div>
        </div>
        <h1 class="mb-3">Masuk</h1>
        <x-flash />
        <form method="post" action="{{ route('login.store') }}" class="d-grid gap-3">
            @csrf
            <x-field name="login" label="Nama pengguna atau email" required autocomplete="username" autofocus />
            <x-field name="password" type="password" label="Kata sandi" required autocomplete="current-password" />
            <div class="form-check"><input class="form-check-input" type="checkbox" name="remember" value="1" id="remember"><label class="form-check-label" for="remember">Tetap masuk di perangkat ini</label></div>
            <button class="btn btn-primary btn-lg fs-6">Masuk</button>
        </form>
        <p class="small text-muted-2 mt-4 mb-0">Lupa kata sandi? Hubungi admin kepegawaian untuk mendapatkan kata sandi sementara.</p>
    </div></section>
    <section class="say">
        <div><h2>{{ $inst->login_headline ?: 'Hadir tepat waktu, tercatat apa adanya.' }}</h2><p>{{ $inst->login_subtext ?: 'Absensi pegawai dengan kamera langsung, verifikasi wajah, dan batas wilayah kerja.' }}</p></div>
        <div class="dayline" aria-hidden="true">
            @foreach ([['Sen', 14, 52], ['Sel', 12, 55], ['Rab', 13, 53], ['Kam', 15, 58], ['Jum', 12, 50]] as [$d, $a, $w])<div>{{ $d }}<i style="--a:{{ $a }}%;--w:{{ $w }}%"></i></div>@endforeach
        </div>
    </section>
</div>
@endsection
