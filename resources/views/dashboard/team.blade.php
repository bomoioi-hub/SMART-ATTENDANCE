@extends('layouts.app')
@section('title', 'Dasbor pimpinan')
@push('scripts')<script src="{{ $v('vendor/chart/chart.umd.min.js') }}" defer></script><script src="{{ $v('js/charts.js') }}" defer></script>@endpush
@section('content')
<x-head title="Dasbor pimpinan" sub="Pegawai yang berada di bawah garis atasan Anda">
    <a class="btn btn-line" href="{{ route('attendance.live', ['type' => 'check_in']) }}"><i class="bi bi-camera-video"></i>Absen saya</a>
</x-head>
@if ($today['active'] === 0)
    <section class="panel"><x-empty icon="people" title="Belum ada bawahan">Admin kepegawaian menetapkan atasan langsung pada data setiap pegawai.</x-empty></section>
@else
<div class="stack">
    @include('dashboard.partials.figures', ['people' => 'bawahan'])
    <div class="grid-2">
        <section class="panel flush"><div class="panel-top"><h2>Menunggu keputusan Anda</h2><a class="small" href="{{ route('approvals.index') }}">Buka persetujuan</a></div>
            @if ($inbox->isEmpty())<x-empty icon="check2-all" title="Tidak ada yang menunggu" />@else
            <table class="table"><tbody>@foreach ($inbox as $t)<tr><td><a class="row-link" href="{{ route('requests.show', [$t->requestable->requestType(), $t->requestable->id]) }}">{{ $t->requestable->employee->name }}</a><br><small>{{ $t->requestable->kindLabel() }}</small></td><td class="n">{{ $t->requestable->start_date->translatedFormat('j M') }}@if (! $t->requestable->end_date->isSameDay($t->requestable->start_date)) – {{ $t->requestable->end_date->translatedFormat('j M') }}@endif</td></tr>@endforeach</tbody></table>@endif
        </section>
        <section class="panel flush"><div class="panel-top"><h2>Anomali tim</h2><a class="small" href="{{ route('anomalies.index') }}">Lihat semua</a></div>
            @if ($anomalies->isEmpty())<x-empty icon="shield-check" title="Tidak ada anomali terbuka" />@else
            <table class="table"><tbody>@foreach ($anomalies as $a)<tr><td><a class="row-link" href="{{ route('anomalies.show', $a) }}">{{ $a->employee->name }}</a><br><small>{{ $a->typeLabel() }}</small></td><td><x-risk :r="$a->risk_level" /></td></tr>@endforeach</tbody></table>@endif
        </section>
    </div>
    <div class="grid-2">@include('dashboard.partials.trend')<div class="stack">
        <section class="panel"><h2>Jam kerja bulan ini</h2><dl class="dl"><dt>Total jam kerja</dt><dd class="num">{{ number_format($workHours, 0, ',', '.') }} jam</dd><dt>Rata-rata per hari hadir</dt><dd class="num">{{ $avgHours === null ? '–' : str_replace('.', ',', $avgHours).' jam' }}</dd></dl></section>
        @include('dashboard.partials.recent')</div></div>
    @include('dashboard.partials.heatmap')
</div>
@endif
{!! json_script('charts', $charts + ['arrivals' => $today['arrivals']]) !!}
@endsection
