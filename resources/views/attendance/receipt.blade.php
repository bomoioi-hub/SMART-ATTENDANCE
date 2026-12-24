@extends('layouts.app')
@section('title', 'Bukti absensi')
@push('styles')<link rel="stylesheet" href="{{ $v('vendor/leaflet/leaflet.css') }}">@endpush
@push('scripts')<script src="{{ $v('vendor/leaflet/leaflet.js') }}" defer></script><script src="{{ $v('js/maps.js') }}" defer></script>@endpush
@section('content')
@php $tone = ['accepted' => ['ok', 'Diterima'], 'pending' => ['warn', 'Menunggu verifikasi'], 'rejected' => ['bad', 'Ditolak']][$event->status]; $ver = $event->verification; @endphp
<x-head title="Bukti absensi" :sub="'Nomor '.$event->receipt_no"><button class="btn btn-line" data-print><i class="bi bi-printer"></i>Cetak</button></x-head>
<div class="grid-2">
    <section class="panel">
        <div class="d-flex align-items-start gap-3 mb-3"><div><div class="text-muted-2">{{ $event->typeLabel() }}</div><div class="today-clock">{{ $event->occurred_at->format('H.i.s') }}</div><div>{{ $event->occurred_at->translatedFormat('l, j F Y') }}</div></div><span class="tag {{ $tone[0] }} ms-auto fs-6">{{ $tone[1] }}</span></div>
        @if ($event->reason && $event->status !== 'accepted')<div class="alert alert-{{ $event->status === 'rejected' ? 'danger' : 'warning' }}"><span>{{ $event->reason }}</span></div>@endif
        <dl class="dl">
            <dt>Pegawai</dt><dd>{{ $event->employee->fullName() }}</dd><dt>NIP</dt><dd class="num">{{ $event->employee->nip ?? $event->employee->employee_number }}</dd><dt>Unit kerja</dt><dd>{{ $event->employee->unit?->name ?? '–' }}</dd>
            <dt>Metode</dt><dd>{{ ['live_ai' => 'Kamera langsung dan verifikasi wajah', 'manual_request' => 'Verifikasi manual', 'admin' => 'Entri admin', 'correction' => 'Koreksi absensi', 'simulation' => 'Data simulasi'][$event->method] ?? $event->method }}</dd>
            <dt>Area</dt><dd>{{ $event->polygon?->name ?? '–' }}@if ($event->distance_m > 0) <span class="text-muted-2">({{ number_format($event->distance_m, 0, ',', '.') }} m di luar batas)</span>@endif</dd>
            @if ($event->accuracy)<dt>Akurasi GPS</dt><dd class="num">±{{ round($event->accuracy) }} m</dd>@endif
            @if ($ver)<dt>Kemiripan wajah</dt><dd class="num">{{ $ver->face_similarity === null ? '–' : number_format($ver->face_similarity, 2, ',', '.') }} <span class="text-muted-2">(ambang {{ number_format($ver->face_threshold, 2, ',', '.') }})</span></dd><dt>Skor liveness</dt><dd class="num">{{ $ver->liveness_score === null ? '–' : number_format($ver->liveness_score, 2, ',', '.') }} <span class="text-muted-2">(ambang {{ number_format($ver->liveness_threshold, 2, ',', '.') }})</span></dd>@endif
            @if ($event->device)<dt>Perangkat</dt><dd>{{ $event->device->label }}</dd>@endif
            @if ($event->reviewer)<dt>Diperiksa oleh</dt><dd>{{ $event->reviewer->name }}@if ($event->review_notes)<div class="fw-normal text-muted-2">{{ $event->review_notes }}</div>@endif</dd>@endif
        </dl>
    </section>
    <div class="stack">
        @if ($event->latitude !== null)<div class="map" data-map="map-data" aria-label="Peta posisi absensi"></div>@else<section class="panel"><x-empty icon="geo-alt" title="Tidak ada koordinat">Lokasi tidak tersedia atau sudah dihapus sesuai kebijakan retensi.</x-empty></section>@endif
        <a class="btn btn-line" href="{{ route('dashboard') }}">Kembali ke dasbor</a>
    </div>
</div>
{!! json_script('map-data', ['areas' => $areas, 'points' => $event->latitude === null ? [] : [['lat' => $event->latitude, 'lng' => $event->longitude, 'name' => $event->employee->name, 'type' => $event->typeLabel(), 'time' => $event->occurred_at->format('H.i'), 'status' => $event->status, 'accuracy' => $event->accuracy]]]) !!}
@endsection
