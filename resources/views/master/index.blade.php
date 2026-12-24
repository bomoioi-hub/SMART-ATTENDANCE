@extends('layouts.app')
@section('title', $def['title'])
@section('content')
<x-head :title="$def['title']" :sub="$def['hint'] ?? null">
    @foreach (['units' => ['departments', 'Bidang'], 'departments' => ['units', 'Unit kerja'], 'positions' => ['employee-types', 'Jenis pegawai'], 'employee-types' => ['positions', 'Jabatan']] as $k => $x)@if ($k === $resource)<a class="btn btn-line" href="{{ route('master.index', $x[0]) }}">{{ $x[1] }}</a>@endif @endforeach
    <a class="btn btn-primary" href="{{ route('master.create', $resource) }}"><i class="bi bi-plus-lg"></i>Tambah</a>
</x-head>
<section class="panel flush"><form class="filters"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari" aria-label="Cari"></form>
    @if ($rows->isEmpty())<x-empty title="Belum ada data" />@else<div class="table-responsive"><table class="table"><thead><tr>@foreach (array_keys($def['columns']) as $c)<th>{{ $c }}</th>@endforeach<th></th></tr></thead><tbody>
    @foreach ($rows as $r)<tr>@foreach (array_values($def['columns']) as $i => $c)@php $x = is_callable($c) && ! is_string($c) ? $c($r) : $r->$c; @endphp<td>@if ($i === 1)<a class="row-link" href="{{ route('master.edit', [$resource, $r->id]) }}">{{ $x }}</a>@elseif ($x === 'Aktif' || $x === 'Default')<span class="tag ok">{{ $x }}</span>@elseif ($x === 'Nonaktif')<span class="tag">{{ $x }}</span>@elseif ($c === 'formula')<code>{{ \Illuminate\Support\Str::limit($x, 70) }}</code>@else{{ $x ?? '–' }}@endif</td>@endforeach
        <td class="text-end"><form method="post" action="{{ route('master.destroy', [$resource, $r->id]) }}" data-confirm="Hapus {{ $r->name }}?">@csrf @method('DELETE')<button class="icon-btn" aria-label="Hapus {{ $r->name }}"><i class="bi bi-trash"></i></button></form></td></tr>@endforeach
    </tbody></table></div><x-pager :rows="$rows" />@endif</section>
@endsection
