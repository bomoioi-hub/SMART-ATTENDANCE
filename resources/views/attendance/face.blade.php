@extends('layouts.app')
@section('title', 'Registrasi wajah')
@push('scripts')<script src="{{ $v('js/camera.js') }}" defer></script>@endpush
@section('content')
<x-head title="Registrasi wajah" sub="Kamera merekam beberapa gambar, lalu server mengubahnya menjadi template angka terenkripsi. Foto dan video tidak disimpan." />
@if ($template)
    <section class="panel" style="max-width:620px"><h2>Wajah Anda sudah terdaftar</h2><dl class="dl"><dt>Didaftarkan</dt><dd>{{ $template->enrolled_at->translatedFormat('j F Y, H.i') }}</dd><dt>Mutu gambar</dt><dd class="num">{{ number_format($template->quality_score * 100, 0) }} dari 100</dd></dl><p class="text-muted-2 mt-3 mb-0">Registrasi ulang memerlukan otorisasi admin kepegawaian. Hubungi mereka bila penampilan Anda banyak berubah.</p></section>
@else
<div class="grid-2" id="camera">
    <div class="stack">
        <div id="notice" class="alert alert-danger m-0" role="alert" hidden></div>
        @unless ($ai['ok'])<div class="alert alert-danger m-0"><i class="bi bi-cpu"></i><span>{{ $ai['message'] }}</span></div>@endunless
        @include('attendance.partials.camera', ['idle' => 'Cari tempat terang, lepas masker dan kacamata hitam, lalu tekan tombol di bawah.'])
        <button class="btn btn-primary" style="min-height:58px;font-size:1.05rem" id="start" @disabled(! $ai['ok'])><i class="bi bi-camera-video"></i><span id="start-label">Mulai registrasi</span></button>
    </div>
    <section class="panel align-self-start"><h2>Pemeriksaan langsung</h2><ul class="signals">
        <li data-signal="face"><i class="bi bi-person"></i><span>Wajah</span><b>–</b></li><li data-signal="light"><i class="bi bi-brightness-high"></i><span>Pencahayaan</span><b>–</b></li><li data-signal="pose"><i class="bi bi-aspect-ratio"></i><span>Posisi wajah</span><b>–</b></li><li data-signal="live"><i class="bi bi-activity"></i><span>Liveness</span><b>–</b></li><li data-signal="match"><i class="bi bi-shield-lock"></i><span>Template</span><b>Belum dibuat</b></li>
    </ul></section>
</div>
{!! json_script('camera-config', ['purpose' => 'enrollment', 'mode' => 'office', 'areas' => [], 'maxAccuracy' => 0, 'urls' => ['start' => route('verification.start')]]) !!}
@endif
@endsection
