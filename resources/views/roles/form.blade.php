@extends('layouts.app')
@section('title', 'Peran')
@section('content')
@php $lock = $role->name === 'super-admin'; $sel = old('permissions', $owned); @endphp
<x-head :title="$role->exists ? 'Peran '.$role->label : 'Tambah peran'" :sub="$lock ? 'Super Admin selalu memiliki seluruh hak akses.' : null" />
<form class="stack" method="post" action="{{ $role->exists ? route('roles.update', $role) : route('roles.store') }}">@csrf @if ($role->exists) @method('PUT') @endif
<section class="panel"><div class="form-grid"><x-field name="label" label="Nama peran" :value="$role->label" required /><x-field name="description" label="Keterangan" :value="$role->description" /></div></section>
<div class="grid-3">@foreach (config('attendance.permissions') as $g => $items)<section class="panel"><h2>{{ $g }}</h2>@foreach ($items as $k => $l)<div class="form-check py-1"><input class="form-check-input" type="checkbox" name="permissions[]" value="{{ $k }}" id="{{ $k }}" @checked($lock || in_array($k, $sel, true)) @disabled($lock)><label class="form-check-label" for="{{ $k }}">{{ $l }}</label></div>@endforeach</section>@endforeach</div>
@unless ($lock)<div class="d-flex gap-2"><button class="btn btn-primary">Simpan peran</button><a class="btn btn-line" href="{{ route('roles.index') }}">Batal</a></div>@endunless</form>
@endsection
