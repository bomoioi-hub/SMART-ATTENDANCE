@extends('layouts.app')
@section('title', $p->exists ? $p->name : 'Area baru')
@push('styles')<link rel="stylesheet" href="{{ $v('vendor/leaflet/leaflet.css') }}"><link rel="stylesheet" href="{{ $v('vendor/geoman/leaflet-geoman.css') }}">@endpush
@push('scripts')<script src="{{ $v('vendor/leaflet/leaflet.js') }}" defer></script><script src="{{ $v('vendor/geoman/leaflet-geoman.js') }}" defer></script><script src="{{ $v('js/maps.js') }}" defer></script>@endpush
@section('content')
<x-head :title="$p->exists ? $p->name : 'Gambar area baru'" sub="Pilih ikon polygon di kiri peta, klik setiap sudut, lalu klik titik pertama untuk menutup bentuk. Menggambar lebih dari satu bentuk menghasilkan MultiPolygon." />
<form method="post" action="{{ $p->exists ? route('geofences.update', $p) : route('geofences.store') }}" class="grid-2">@csrf @if ($p->exists) @method('PUT') @endif
    <input type="hidden" name="geojson" id="geojson" value="{{ old('geojson', $p->geojson) }}">
    <div class="stack">
        <div class="d-flex gap-2"><div class="picker flex-grow-1"><input class="form-control" id="place" type="text" placeholder="Cari tempat atau ketik koordinat, misalnya 3.5859, 98.6728" aria-label="Cari lokasi" autocomplete="off"><div class="menu" id="place-results" hidden></div></div><button type="button" class="btn btn-line" id="place-go">Cari</button><button type="button" class="btn btn-line" id="my-place" aria-label="Lokasi saya"><i class="bi bi-crosshair"></i></button></div>
        <div class="map tall" id="editor" aria-label="Editor area"></div>
        <section class="panel"><div class="grid-eq"><dl class="dl align-content-start"><dt>Luas</dt><dd id="area-size" class="num">–</dd><dt>Bagian</dt><dd id="area-parts">–</dd>@if ($p->exists)<dt>Uji titik</dt><dd><button type="button" class="btn btn-sm btn-line" id="test-point" data-url="{{ route('geofences.test', $p) }}">Pilih titik</button><div id="test-result" class="fw-normal mt-1" aria-live="polite"></div></dd>@endif</dl><div><label class="form-label" for="coords">Titik batas (latitude, longitude)</label><textarea class="form-control mono" id="coords" rows="5" readonly></textarea></div></div></section>
    </div>
    <div class="stack">
        <section class="panel d-grid gap-3"><x-field name="name" label="Nama area" :value="$p->name" required /><x-field name="work_location_id" type="select" label="Lokasi kerja" :value="$p->work_location_id" :options="['' => 'Tidak ditentukan'] + $locations->all()" /><div class="d-flex gap-4"><x-field name="color" type="color" label="Warna" :value="$p->color" /><x-field name="is_active" type="boolean" label="Aktif" :value="$p->is_active" /></div><x-field name="is_travel_area" type="boolean" label="Khusus dinas luar" :value="$p->is_travel_area" help="Hanya dipakai saat pegawai berdinas luar ke area ini." /></section>
        <section class="panel d-grid gap-3"><h2 class="m-0">Yang diperbolehkan absen</h2><x-field name="access_mode" type="select" label="Akses" :value="$p->access_mode" :options="['all' => 'Semua pegawai', 'restricted' => 'Hanya unit dan pegawai berikut']" />
            @php $su = array_map('intval', old('units', $p->access->pluck('unit_id')->filter()->all())); @endphp
            <div><span class="form-label d-block">Unit kerja</span><div class="d-grid gap-1" style="max-height:200px;overflow:auto">@foreach ($units as $k => $n)<div class="form-check"><input class="form-check-input" type="checkbox" name="units[]" value="{{ $k }}" id="u{{ $k }}" @checked(in_array($k, $su, true))><label class="form-check-label" for="u{{ $k }}">{{ $n }}</label></div>@endforeach</div></div>
            <x-picker name="employees[]" label="Pegawai tertentu" :items="$p->access->map->employee->filter()" help="Pegawai yang ditugaskan langsung hanya boleh absen di area yang ditugaskan kepadanya." /></section>
        <section class="panel d-grid gap-3"><h2 class="m-0">Waktu penggunaan</h2><x-field name="active_days" type="weekdays" label="Hari" :value="$p->active_days ?? [1, 2, 3, 4, 5, 6, 7]" /><div class="form-grid"><x-field name="time_start" type="time" label="Dari jam" :value="$p->time_start" /><x-field name="time_end" type="time" label="Sampai jam" :value="$p->time_end" /><x-field name="valid_from" type="date" label="Berlaku mulai" :value="$p->valid_from" /><x-field name="valid_until" type="date" label="Berlaku sampai" :value="$p->valid_until" /></div></section>
        <div class="d-flex gap-2"><button class="btn btn-primary">Simpan area</button><a class="btn btn-line" href="{{ route('geofences.index') }}">Batal</a></div>
    </div>
</form>
{!! json_script('editor-data', ['geometry' => old('geojson') ? json_decode(old('geojson'), true) : ($p->exists ? $p->geometry() : null), 'others' => $others]) !!}
@endsection
