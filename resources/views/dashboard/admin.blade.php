@extends('layouts.app')
@section('title', 'Dasbor')
@push('scripts')<script src="{{ $v('vendor/chart/chart.umd.min.js') }}" defer></script><script src="{{ $v('js/charts.js') }}" defer></script>@endpush
@section('content')
<x-head title="Dasbor" :sub="$scope">
    <span class="text-muted-2 small align-self-center">Diperbarui <span id="live-at" class="num">{{ now()->format('H.i.s') }}</span></span>
    @can('reports.view')<a class="btn btn-line" href="{{ route('reports.show', 'daily') }}"><i class="bi bi-file-bar-graph"></i>Laporan hari ini</a>@endcan
</x-head>
<div class="stack">
    @include('dashboard.partials.figures', ['people' => 'pegawai aktif'])
    @if ($system)
        <div class="sysline">
            <span style="--state:var({{ $system['ai']['ok'] ? '--ok' : '--bad' }})">Layanan AI {{ $system['ai']['ok'] ? 'aktif' : 'tidak aktif' }}</span>
            <span style="--state:var(--ok)">Database aktif</span>
            <span style="--state:var({{ ['full' => '--ok', 'trial' => '--info'][$system['license']] ?? '--bad' }})">{{ ['full' => 'Lisensi versi penuh', 'trial' => 'Lisensi trial, sisa '.$system['days_left'].' hari', 'expired' => 'Trial berakhir', 'invalid' => 'Lisensi tidak valid', 'none' => 'Belum ada lisensi'][$system['license']] }}</span>
            <a class="ms-md-auto" href="{{ route('health') }}">Kesehatan sistem</a>
        </div>
    @endif
    <div class="grid-2">@include('dashboard.partials.trend')<div class="stack">@include('dashboard.partials.recent')</div></div>
    <div class="grid-2">
        <section class="panel"><h2>Kehadiran per unit, 30 hari terakhir</h2><div class="chart tall"><canvas id="c-units" role="img" aria-label="Perbandingan kehadiran antarunit"></canvas></div></section>
        <section class="panel"><h2>Distribusi status, 30 hari terakhir</h2><div class="chart tall"><canvas id="c-status" role="img" aria-label="Distribusi status kehadiran"></canvas></div></section>
    </div>
    <div class="grid-3">
        @include('dashboard.partials.heatmap')
        <section class="panel"><h2>Rata-rata jam kerja per hari</h2><div class="chart tall"><canvas id="c-hours" role="img" aria-label="Rata-rata jam kerja per unit"></canvas></div></section>
        <section class="panel"><h2>Anomali menurut jenis</h2>@if (count($charts['anomalies']))<div class="chart tall"><canvas id="c-anomaly" role="img" aria-label="Anomali menurut jenis"></canvas></div>@else<x-empty icon="shield-check" title="Tidak ada anomali">Dalam 30 hari terakhir.</x-empty>@endif</section>
    </div>
</div>
{!! json_script('charts', $charts + ['arrivals' => $today['arrivals']]) !!}
@endsection
