@extends('layouts.app')
@section('title', $label)
@push('styles')<link rel="stylesheet" href="{{ $v('vendor/leaflet/leaflet.css') }}">@endpush
@push('scripts')<script src="{{ $v('vendor/leaflet/leaflet.js') }}" defer></script><script src="{{ $v('js/maps.js') }}" defer></script><script src="{{ $v('js/camera.js') }}" defer></script>@endpush
@section('content')
<x-head :title="$label" :sub="$day->isWork() ? 'Jadwal '.$day->name.', '.$day->hours() : $day->name">
    <div class="dropdown"><button class="btn btn-line dropdown-toggle" data-bs-toggle="dropdown">Jenis absen</button><div class="dropdown-menu dropdown-menu-end">@foreach (\App\Models\AttendanceEvent::TYPES as $t => $l)<a @class(['dropdown-item', 'active' => $t === $type]) href="{{ route('attendance.live', ['type' => $t]) }}">{{ $l }}</a>@endforeach</div></div>
</x-head>
<div class="grid-2" id="camera">
    <div class="stack">
        <div id="notice" class="alert alert-danger m-0" role="alert" hidden></div>
        @if ($blocked)<div class="alert alert-warning m-0"><i class="bi bi-calendar-x"></i><span>{{ $blocked }}</span></div>
        @elseif (! $enrolled)<div class="alert alert-warning m-0"><i class="bi bi-person-bounding-box"></i><span>Wajah Anda belum terdaftar.</span><a class="ms-auto fw-semibold" href="{{ route('face') }}">Daftarkan wajah</a></div>
        @elseif (! $ai['ok'])<div class="alert alert-danger m-0"><i class="bi bi-cpu"></i><span>{{ $ai['message'] }} Gunakan verifikasi manual di bawah sampai layanan pulih.</span></div>@endif
        @include('attendance.partials.camera', ['idle' => 'Kamera menyala setelah Anda menekan tombol. Lepas masker dan kacamata hitam, lalu ikuti gerakan yang diminta.'])
        <button class="btn btn-primary" style="min-height:58px;font-size:1.05rem" id="start" @disabled($blocked || ! $enrolled || ! $ai['ok'])><i class="bi bi-camera-video"></i><span id="start-label">Mulai verifikasi</span></button>
        @if (setting('attendance.manual_request_enabled') && ! $blocked)
        <details class="panel" id="manual" @if (! $ai['ok'] || ! $enrolled) open @endif>
            <summary class="fw-semibold">Tidak bisa memakai kamera? Ajukan verifikasi manual</summary>
            <form method="post" action="{{ route('attendance.manual') }}" id="manual-form" class="d-grid gap-3 mt-3">@csrf
                <input type="hidden" name="type" value="{{ $type }}">@foreach (['latitude', 'longitude', 'accuracy', 'timestamp'] as $h)<input type="hidden" name="{{ $h }}">@endforeach
                <p class="text-muted-2 mb-0">Waktu server dicatat sekarang. Admin kepegawaian akan memeriksa alasan dan lokasi Anda.</p>
                <x-field name="reason" type="textarea" label="Alasan" required help="Misalnya kamera rusak, hambatan penglihatan, atau wajah terluka." />
                <div><button class="btn btn-line">Ajukan verifikasi manual</button></div>
            </form>
        </details>@endif
    </div>
    <div class="stack">
        <section class="panel">
            <div class="who mb-2"><x-avatar :e="$e" /><div><b>{{ $e->fullName() }}</b><div class="small text-muted-2">{{ $e->nip ? 'NIP '.$e->nip : $e->employee_number }}</div></div><b class="ms-auto num" data-clock></b></div>
            <ul class="signals">
                <li data-signal="face"><i class="bi bi-person"></i><span>Wajah</span><b>–</b></li>
                <li data-signal="light"><i class="bi bi-brightness-high"></i><span>Pencahayaan</span><b>–</b></li>
                <li data-signal="pose"><i class="bi bi-aspect-ratio"></i><span>Posisi wajah</span><b>–</b></li>
                <li data-signal="live"><i class="bi bi-activity"></i><span>Liveness</span><b>–</b></li>
                <li data-signal="match"><i class="bi bi-fingerprint"></i><span>Kecocokan wajah</span><b>–</b></li>
                <li data-signal="gps"><i class="bi bi-broadcast-pin"></i><span>GPS</span><b>Mencari…</b></li>
                <li data-signal="area"><i class="bi bi-bounding-box"></i><span>Area absensi</span><b>–</b></li>
                <li data-s="{{ $blocked ? 'warn' : 'ok' }}"><i class="bi bi-calendar-check"></i><span>Jadwal</span><b>{{ $blocked ? 'Tidak dapat absen' : ($day->isWork() ? $day->hours() : 'Sesuai') }}</b></li>
            </ul>
        </section>
        <div class="map" id="map" data-map="map-data" aria-label="Peta area absensi"></div>
        <p class="small text-muted-2 m-0">Video tidak disimpan. Server hanya menyimpan skor verifikasi, waktu, dan koordinat absensi. <a href="{{ route('privacy.index') }}">Kebijakan privasi</a></p>
    </div>
</div>
{!! json_script('map-data', ['areas' => $areas]) !!}
{!! json_script('camera-config', ['purpose' => $type, 'mode' => $mode, 'areas' => $areas, 'maxAccuracy' => setting('attendance.gps_max_accuracy'), 'urls' => ['start' => route('verification.start')]]) !!}
@endsection
