@extends('layouts.app')
@section('title', 'Alur persetujuan')
@section('content')
<x-head title="Alur persetujuan" sub="Langkah dijalankan berurutan. Langkah tanpa penyetuju yang aktif dilewati dan tercatat; bila semuanya terlewati, pengajuan diteruskan ke admin kepegawaian."><a class="btn btn-line" href="{{ route('master.index', 'leave-types') }}">Jenis cuti</a></x-head>
<div class="grid-eq">@foreach ($rows as $w)
    <form class="panel" method="post" action="{{ route('workflows.update', $w) }}" data-repeat>@csrf @method('PUT')
        <div class="panel-top"><h2>{{ $w->name }}</h2><div class="form-check form-switch"><input type="hidden" name="is_active" value="0"><input class="form-check-input" type="checkbox" role="switch" id="wf{{ $w->id }}" name="is_active" value="1" @checked($w->is_active)><label class="form-check-label" for="wf{{ $w->id }}">Aktif</label></div></div>
        <div data-items class="d-grid gap-2">@foreach ($w->steps as $i => $s)@include('approvals.partials.step', ['i' => $i, 's' => $s])@endforeach</div>
        <template>@include('approvals.partials.step', ['i' => '__i__', 's' => null])</template>
        <div class="d-flex gap-2 mt-3"><button type="button" class="btn btn-sm btn-line" data-add><i class="bi bi-plus-lg"></i>Tambah langkah</button><button class="btn btn-sm btn-primary ms-auto">Simpan alur</button></div>
    </form>@endforeach</div>
@endsection
