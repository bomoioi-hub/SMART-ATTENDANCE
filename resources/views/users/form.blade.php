@extends('layouts.app')
@section('title', 'Pengguna')
@section('content')
<x-head :title="$u->exists ? 'Ubah pengguna' : 'Tambah pengguna'" />
<form class="panel" style="max-width:860px" method="post" action="{{ $u->exists ? route('users.update', $u) : route('users.store') }}">@csrf @if ($u->exists) @method('PUT') @endif
<div class="form-grid"><x-field name="name" label="Nama" :value="$u->name" required /><x-field name="username" label="Username" :value="$u->username" required autocomplete="off" /><x-field name="email" type="email" label="Email" :value="$u->email" required /><x-field name="password" type="password" :label="$u->exists ? 'Kata sandi baru' : 'Kata sandi sementara'" :required="! $u->exists" :help="$u->exists ? 'Kosongkan bila tidak diganti.' : 'Minimal 10 karakter, huruf dan angka.'" autocomplete="new-password" /><x-picker name="employee_id" label="Terhubung dengan pegawai" :value="$u->employee" /><x-field name="is_active" type="boolean" label="Akun aktif" :value="$u->is_active" />
<div class="wide"><span class="form-label d-block">Peran</span><div class="d-flex flex-wrap gap-3">@foreach ($roles as $r)<div class="form-check"><input class="form-check-input" type="checkbox" name="roles[]" value="{{ $r->name }}" id="r{{ $r->id }}" @checked(in_array($r->name, old('roles', $u->roles->pluck('name')->all()), true))><label class="form-check-label" for="r{{ $r->id }}">{{ $r->label ?: $r->name }}</label></div>@endforeach</div></div></div>
<div class="d-flex gap-2 mt-4"><button class="btn btn-primary">Simpan</button><a class="btn btn-line" href="{{ route('users.index') }}">Batal</a></div></form>
@endsection
