@extends('layouts.app')
@section('title', 'Persetujuan')
@section('content')
<x-head title="Persetujuan" sub="Pengajuan yang menunggu keputusan Anda, termasuk yang didelegasikan kepada Anda." />
@if ($rows->isEmpty())<section class="panel"><x-empty icon="check2-all" title="Semua sudah diputuskan" /></section>@else
<div class="stack">@foreach ($rows as $t)@php $r = $t->requestable; @endphp
    <form class="panel" method="post" action="{{ route('approvals.decide', $t) }}">@csrf
        <div class="d-flex flex-wrap gap-3 align-items-start"><x-avatar :name="$r->employee->name" /><div class="me-auto" style="flex:1 1 260px"><a class="fw-bold text-reset" href="{{ route('requests.show', [$r->requestType(), $r->id]) }}">{{ $r->employee->fullName() }}</a><div>{{ $r->kindLabel() }}, {{ $r->start_date->translatedFormat('j M Y') }}@if (! $r->end_date->isSameDay($r->start_date)) – {{ $r->end_date->translatedFormat('j M Y') }}@endif</div><div class="text-muted-2 small">{{ $r->employee->unit?->name }} · diajukan {{ $r->submitted_at?->diffForHumans() }}@if ($r->document_path) · <a href="{{ route('requests.document', [$r->requestType(), $r->id]) }}">dokumen</a>@endif</div><p class="mt-2 mb-0">{{ $r->reason }}</p></div>
        <div class="d-flex gap-2 flex-wrap" style="flex:0 1 400px"><input class="form-control" style="flex:1 1 170px" name="notes" placeholder="Catatan (wajib bila menolak)" aria-label="Catatan"><button class="btn btn-primary" name="decision" value="approve">Setujui</button><button class="btn btn-danger-line" name="decision" value="reject">Tolak</button></div></div>
    </form>@endforeach
    {{ $rows->links() }}</div>@endif
@if ($recent->isNotEmpty())<section class="panel flush mt-3"><h2>Keputusan terakhir Anda</h2><div class="table-responsive"><table class="table"><tbody>@foreach ($recent as $h)@if ($h->requestable)<tr><td><a class="row-link" href="{{ route('requests.show', [$h->requestable->requestType(), $h->requestable->id]) }}">{{ $h->requestable->employee->name }}</a></td><td>{{ $h->requestable->kindLabel() }}</td><td><span class="tag {{ $h->action === 'approved' ? 'ok' : 'bad' }}">{{ $h->action === 'approved' ? 'Disetujui' : 'Ditolak' }}</span></td><td class="n"><small>{{ $h->created_at->diffForHumans() }}</small></td></tr>@endif @endforeach</tbody></table></div></section>@endif
@endsection
