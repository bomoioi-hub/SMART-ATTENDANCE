@extends('layouts.app')
@section('title', 'Peta absensi')
@push('styles')<link rel="stylesheet" href="{{ $v('vendor/leaflet/leaflet.css') }}">@endpush
@push('scripts')<script src="{{ $v('vendor/leaflet/leaflet.js') }}" defer></script><script src="{{ $v('js/maps.js') }}" defer></script>@endpush
@section('content')
<x-head title="Peta absensi" :sub="$date->translatedFormat('l, j F Y').', '.count($points).' titik'" />
<section class="panel flush"><form class="filters"><input class="form-control" type="date" name="date" value="{{ $date->toDateString() }}" aria-label="Tanggal" data-autosubmit><span class="tag ok">Diterima</span><span class="tag warn">Menunggu verifikasi</span><span class="tag bad">Ditolak</span></form><div class="map tall" style="border:0;border-radius:0" data-map="map-data" data-wheel="1"></div></section>
{!! json_script('map-data', ['areas' => $areas, 'points' => $points]) !!}
@endsection
