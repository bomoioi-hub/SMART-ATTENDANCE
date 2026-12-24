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
        <div><h2>{{ $inst->login_headline ?: 'Wajah cocok, lokasi benar, jam tercatat' }}</h2><p>{{ $inst->login_subtext ?: 'Kamera memeriksa orangnya secara langsung, GPS memeriksa tempatnya, dan server mencatat jamnya.' }}</p></div>
        <figure class="daycard" role="img" aria-label="Contoh satu hari kerja: masuk 07.24, istirahat 12.00 sampai 13.00, pulang 16.06">
            @foreach ([0, 3, 6, 9] as $h)<div class="hr" style="--at:{{ $h * 60 }}"><span>{{ sprintf('%02d.00', $h + 6) }}</span></div>@endforeach
            <span class="work" style="--at:84;--len:522"></span><span class="rest" style="--at:360;--len:60"></span>
            <div class="pt" style="--at:84"><b>07.24</b>Masuk<small>Wajah cocok, di dalam area kantor</small></div>
            <div class="pt" style="--at:360"><b>12.00</b>Istirahat<small>Kembali pukul 13.00</small></div>
            <div class="pt" style="--at:606"><b>16.06</b>Pulang<small>7 jam 42 menit bekerja</small></div>
        </figure>
        <p class="m-0 small">Contoh catatan satu hari kerja</p>
    </section>
</div>
@endsection
