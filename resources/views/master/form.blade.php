@extends('layouts.app')
@section('title', $def['singular'])
@section('content')
<x-head :title="($row->exists ? 'Ubah ' : 'Tambah ').mb_strtolower($def['singular'])" :sub="$def['hint'] ?? null" />
<form class="panel" style="max-width:960px" method="post" action="{{ $row->exists ? route('master.update', [$resource, $row->id]) : route('master.store', $resource) }}">@csrf @if ($row->exists) @method('PUT') @endif
    <div class="form-grid">@foreach ($fields as $name => $f)@php $val = $f['virtual'] ? ($row->day_overrides[5][str_replace('friday_', '', $name).'_time'] ?? null) : $row->$name; @endphp<x-field :name="$name" :label="$f['label']" :type="$f['type']" :value="$val" :options="$f['options']" :help="$f['help']" :required="str_starts_with($f['rules'], 'required') && $f['type'] !== 'weekdays'" />@endforeach</div>
    <div class="d-flex gap-2 mt-4"><button class="btn btn-primary">Simpan</button><a class="btn btn-line" href="{{ route('master.index', $resource) }}">Batal</a></div>
</form>
@endsection
