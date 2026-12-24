@extends('layouts.base')
@section('title', 'Verifikasi dua langkah')
@section('body')
<div class="d-grid min-vh-100 p-3" style="place-items:center"><div class="panel w-100" style="max-width:400px">
    <h1 class="mb-2">Verifikasi dua langkah</h1>
    <p class="text-muted-2">Masukkan enam angka dari aplikasi autentikator, atau salah satu kode pemulihan.</p>
    <x-flash />
    <form method="post" action="{{ route('two-factor.verify') }}" class="d-grid gap-3">@csrf
        <x-field name="code" label="Kode" required autocomplete="one-time-code" autofocus />
        <button class="btn btn-primary">Lanjutkan</button>
    </form>
</div></div>
@endsection
