@extends('layouts.app')
@section('title', 'Pengajuan')
@section('content')
@php use App\Services\Approval\RequestTypes; $q = $all ? ['scope' => 'all'] : []; @endphp
<x-head :title="$all ? 'Semua pengajuan' : 'Pengajuan saya'">@if (! $all && auth()->user()->employee)<a class="btn btn-primary" href="{{ route('requests.create', $type) }}"><i class="bi bi-plus-lg"></i>Ajukan {{ mb_strtolower(RequestTypes::LABELS[$type]) }}</a>@endif</x-head>
<section class="panel flush">
    <div class="tabs">@foreach (RequestTypes::LABELS as $k => $l)<a @class(['on' => $k === $type]) href="{{ route('requests.index', $q + ['type' => $k]) }}">{{ $l }}</a>@endforeach</div>
    <form class="filters">@foreach ($q + ['type' => $type] as $k => $x)<input type="hidden" name="{{ $k }}" value="{{ $x }}">@endforeach
        @if ($all)<input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama atau NIP" aria-label="Cari pegawai">@endif
        <select class="form-select" name="status" aria-label="Status" data-autosubmit><option value="">Semua status</option>@foreach (\App\Models\LeaveRequest::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $l }}</option>@endforeach</select>
    </form>
    @if ($rows->isEmpty())<x-empty :icon="RequestTypes::ICONS[$type]" title="Belum ada pengajuan" />@else
    <div class="table-responsive"><table class="table"><thead><tr><th>Nomor</th>@if ($all)<th>Pegawai</th>@endif<th>Jenis</th><th>Tanggal</th><th>Status</th></tr></thead><tbody>
    @foreach ($rows as $r)<tr><td><a class="row-link num" href="{{ route('requests.show', [$type, $r->id]) }}">{{ $r->request_no }}</a></td>@if ($all)<td>{{ $r->employee->name }}<br><small>{{ $r->employee->unit?->name }}</small></td>@endif<td>{{ $r->kindLabel() }}</td><td>{{ $r->start_date->translatedFormat('j M Y') }}@if (! $r->end_date->isSameDay($r->start_date)) – {{ $r->end_date->translatedFormat('j M Y') }}@endif</td><td><x-req-status :s="$r->status" /></td></tr>@endforeach
    </tbody></table></div><x-pager :rows="$rows" />@endif
</section>
@endsection
