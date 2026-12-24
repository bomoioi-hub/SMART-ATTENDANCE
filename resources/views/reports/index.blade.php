@extends('layouts.app')
@section('title', 'Laporan')
@section('content')
<x-head title="Laporan" sub="Setiap laporan dapat disaring lalu diunduh sebagai PDF, Excel, atau CSV." />
<div class="grid-3">@foreach ($groups as $g => $items)<section class="panel"><h2>{{ $g }}</h2>@foreach ($items as $d)<div class="py-2"><a class="fw-semibold" href="{{ route('reports.show', $d['key']) }}">{{ $d['title'] }}</a><div class="small text-muted-2">{{ $d['hint'] }}</div></div>@endforeach</section>@endforeach</div>
@endsection
