@extends('layouts.app')
@section('title', 'Dasbor')
@section('content')
@php
    $in = $record?->check_in_at; $out = $record?->check_out_at;
    $boss = $e->supervisor?->fullName();
@endphp
<div class="stack">
    <section class="panel">
        <div class="d-flex flex-wrap gap-3 align-items-center mb-3">
            <div class="who me-auto"><x-avatar :e="$e" lg /><div><h1 class="mb-1">{{ $e->fullName() }}</h1><div class="text-muted-2">{{ collect([$e->nip ? 'NIP '.$e->nip : $e->employee_number, $e->position?->name, $e->unit?->name])->filter()->implode(' · ') }}</div><div class="text-muted-2">Atasan: {{ $boss ?? 'belum ditetapkan' }}</div></div></div>
            <div class="text-md-end"><div class="today-clock" data-clock>{{ now()->format('H.i.s') }}</div><div class="text-muted-2">{{ now()->translatedFormat('l, j F Y') }}</div></div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center"><b>{{ $day->isWork() ? $day->name.', '.$day->hours() : $day->name }}</b>@if ($record)<x-status :r="$record" />@elseif ($day->isWork())<span class="tag">Belum absen</span>@endif</div>
        <x-rail :day="$day" :in="$in" :out="$out" :late="$record?->late_minutes > 0" now />
        @unless ($enrolled)<div class="alert alert-warning mt-3 mb-0"><i class="bi bi-person-bounding-box"></i><span>Wajah Anda belum terdaftar, jadi absensi kamera belum dapat dipakai.</span><a class="ms-auto fw-semibold text-nowrap" href="{{ route('face') }}">Daftarkan wajah</a></div>@endunless
        <div class="punch mt-3">
            <a class="btn {{ $in ? 'btn-line' : 'btn-primary' }}" href="{{ route('attendance.live', ['type' => 'check_in']) }}"><i class="bi bi-box-arrow-in-right"></i>{{ $in ? 'Masuk '.$in->format('H.i') : 'Absen masuk' }}</a>
            <a class="btn {{ $in && ! $out ? 'btn-primary' : 'btn-line' }}" href="{{ route('attendance.live', ['type' => 'check_out']) }}"><i class="bi bi-box-arrow-right"></i>{{ $out ? 'Pulang '.$out->format('H.i') : 'Absen pulang' }}</a>
        </div>
        <div class="dropdown mt-2"><button type="button" class="btn btn-line w-100" data-bs-toggle="dropdown" aria-expanded="false">Istirahat, lembur, atau dinas<i class="bi bi-chevron-down"></i></button><div class="dropdown-menu w-100">@foreach (['break_start' => 'Mulai istirahat', 'break_end' => 'Selesai istirahat', 'overtime_in' => 'Mulai lembur', 'overtime_out' => 'Selesai lembur', 'travel_in' => 'Masuk dinas', 'travel_out' => 'Pulang dinas'] as $t => $l)<a class="dropdown-item py-2" href="{{ route('attendance.live', ['type' => $t]) }}">{{ $l }}</a>@endforeach</div></div>
    </section>
    <div class="figures">
        <div><b>{{ $metrics['hari_hadir'] }}<small class="text-muted-2 fs-6"> / {{ $metrics['hari_kerja'] }}</small></b><span>Hari hadir bulan ini</span></div>
        <div><b>{{ $metrics['terlambat'] }}</b><span>Kali terlambat</span></div>
        <div><b>{{ str_replace('.', ',', round($metrics['jam_kerja'], 1)) }}</b><span>Jam kerja</span></div>
        @foreach ($balances as $b)<div><b>{{ $b['left'] }}<small class="text-muted-2 fs-6"> / {{ $b['quota'] }}</small></b><span>Sisa {{ mb_strtolower($b['name']) }}</span></div>@endforeach
        <div><b>{{ $score === null ? '–' : str_replace('.', ',', round($score, 1)) }}</b><span>Skor disiplin</span></div>
    </div>
    <div class="grid-2">
        <section class="panel flush"><div class="panel-top"><h2>Tujuh hari terakhir</h2><a class="small" href="{{ route('attendance.history') }}">Riwayat lengkap</a></div>
            @if ($history->isEmpty())<x-empty icon="calendar3" title="Belum ada riwayat" />@else
            <div class="table-responsive"><table class="table"><thead><tr><th>Tanggal</th><th class="n">Masuk</th><th class="n">Pulang</th><th>Status</th></tr></thead><tbody>@foreach ($history as $r)<tr><td>{{ $r->work_date->translatedFormat('D, j M') }}</td><td class="n">{{ $r->check_in_at?->format('H.i') ?? '–' }}</td><td class="n">{{ $r->check_out_at?->format('H.i') ?? '–' }}</td><td><x-status :r="$r" /></td></tr>@endforeach</tbody></table></div>@endif
        </section>
        <div class="stack">
            <section class="panel flush"><div class="panel-top"><h2>Pengajuan terakhir</h2><a class="btn btn-sm btn-line" href="{{ route('requests.create', 'leave') }}">Ajukan</a></div>
                @if ($requests->isEmpty())<x-empty icon="file-earmark-text" title="Belum ada pengajuan" />@else
                <table class="table"><tbody>@foreach ($requests as $r)<tr><td><a class="row-link" href="{{ route('requests.show', [$r->requestType(), $r->id]) }}">{{ $r->kindLabel() }}</a><br><small>{{ $r->start_date->translatedFormat('j M Y') }}</small></td><td class="text-end"><x-req-status :s="$r->status" /></td></tr>@endforeach</tbody></table>@endif
            </section>
            <section class="panel"><h2>Lokasi absensi yang berlaku</h2>@forelse ($areas as $a)<div class="d-flex align-items-center gap-2 py-1"><i class="bi bi-geo-alt" style="color:{{ $a->color }}"></i>{{ $a->name }}</div>@empty<span class="text-muted-2">Belum ada area yang berlaku untuk Anda saat ini.</span>@endforelse</section>
        </div>
    </div>
</div>
@endsection
