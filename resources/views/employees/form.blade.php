@extends('layouts.app')
@section('title', $e->exists ? 'Ubah pegawai' : 'Tambah pegawai')
@section('content')
@php $opt = fn ($list, $none = 'Belum ditentukan') => ['' => $none] + $list->all(); @endphp
<x-head :title="$e->exists ? 'Ubah data '.$e->name : 'Tambah pegawai'" />
<form method="post" action="{{ $e->exists ? route('employees.update', $e) : route('employees.store') }}" enctype="multipart/form-data" class="stack" style="max-width:1080px">@csrf @if ($e->exists) @method('PUT') @endif
    <section class="panel"><h2>Identitas</h2><div class="form-grid">
        <x-field name="employee_number" label="ID pegawai" :value="$e->employee_number" required /><x-field name="nip" label="NIP" :value="$e->nip" /><x-field name="nik" label="NIK" :help="$e->nik ? 'Sudah tersimpan terenkripsi. Isi hanya bila ingin mengganti.' : 'Opsional, 16 angka, disimpan terenkripsi.'" inputmode="numeric" autocomplete="off" />
        <x-field name="front_title" label="Gelar depan" :value="$e->front_title" /><x-field name="name" label="Nama lengkap" :value="$e->name" required /><x-field name="back_title" label="Gelar belakang" :value="$e->back_title" />
        <x-field name="email" type="email" label="Email" :value="$e->email" /><x-field name="phone" label="Nomor telepon" :value="$e->phone" /><x-field name="photo" type="file" label="Foto profil" help="JPG, PNG, atau WebP, maksimal 2 MB. Tidak dipakai untuk verifikasi wajah." accept="image/jpeg,image/png,image/webp" />
    </div></section>
    <section class="panel"><h2>Kepegawaian</h2><div class="form-grid">
        <x-field name="employee_type_id" type="select" label="Jenis pegawai" :value="$e->employee_type_id" :options="$opt($types)" /><x-field name="employment_status" label="Status kepegawaian" :value="$e->employment_status" /><x-field name="position_id" type="select" label="Jabatan" :value="$e->position_id" :options="$opt($positions)" />
        <x-field name="rank" label="Pangkat" :value="$e->rank" :help="setting('attendance.multi_site_ranks') ? 'Pangkat '.setting('attendance.multi_site_ranks').' boleh absen di semua lokasi SVP yang didaftarkan Super Admin.' : null" /><x-field name="grade" label="Golongan" :value="$e->grade" /><x-field name="joined_at" type="date" label="Tanggal mulai bekerja" :value="$e->joined_at" />
        <x-field name="unit_id" type="select" label="Unit kerja" :value="$e->unit_id" :options="$opt($units)" /><x-field name="subunit_id" type="select" label="Subunit kerja" :value="$e->subunit_id" :options="$opt($units, 'Tidak ada')" /><x-field name="work_location_id" type="select" label="Lokasi kerja" :value="$e->work_location_id" :options="$opt($locations)" />
        <x-field name="is_active" type="boolean" label="Pegawai aktif" :value="$e->is_active" />
    </div></section>
    <section class="panel"><h2>Garis atasan</h2><div class="form-grid">
        <x-picker name="supervisor_id" label="Atasan langsung" :value="$e->supervisor" :except="$e->id" help="Pegawai itu sendiri dan bawahannya tidak muncul dalam pencarian." /><x-picker name="second_supervisor_id" label="Atasan tingkat kedua" :value="$e->secondSupervisor" /><x-picker name="approver_id" label="Pejabat penyetuju" :value="$e->approver" />
    </div></section>
    <section class="panel"><h2>Jadwal dan lokasi absensi</h2><div class="form-grid">
        <x-field name="work_schedule_id" type="select" label="Jadwal kerja khusus" :value="$e->work_schedule_id" :options="$opt($schedules, 'Ikuti jadwal unit atau default')" help="Shift bergilir diatur di menu Penugasan shift." />
        @if ($e->isMultiSite() && ! auth()->user()->isSuperAdmin())<div class="wide"><span class="form-label d-block">Batasi ke area tertentu</span><div>{{ $e->locationAccess->map(fn ($a) => $a->polygon?->name)->filter()->implode(', ') ?: 'Tidak dibatasi khusus' }}</div><div class="form-text">Penugasan area untuk pangkat SVP hanya dapat diubah oleh Super Admin.</div></div>@else<div class="wide"><span class="form-label d-block">Batasi ke area tertentu</span><div class="d-flex flex-wrap gap-3">@foreach ($polygons as $k => $n)<div class="form-check"><input class="form-check-input" type="checkbox" name="polygons[]" value="{{ $k }}" id="pg{{ $k }}" @checked(in_array($k, array_map('intval', old('polygons', $selected))))><label class="form-check-label" for="pg{{ $k }}">{{ $n }}</label></div>@endforeach</div><div class="form-text">Bila tidak ada yang dipilih, pegawai mengikuti area unitnya dan area yang terbuka untuk semua.</div></div>@endif
    </div></section>
    <section class="panel"><h2>Akun</h2><div class="form-grid">
        <x-field name="username" label="Username" :value="$e->user?->username" :help="$e->user ? null : 'Isi untuk membuat akun. Kata sandi sementara ditampilkan setelah disimpan. Email wajib diisi.'" autocomplete="off" />
        <x-field name="role" type="select" label="Peran" :value="$e->user?->roles->first()?->name ?? 'pegawai'" :options="$roles->pluck('label', 'name')->all()" />
        @if ($e->exists)<x-field name="change_reason" label="Alasan perubahan" help="Tersimpan di riwayat pegawai dan audit log." />@endif
    </div></section>
    <div class="d-flex gap-2"><button class="btn btn-primary">Simpan</button><a class="btn btn-line" href="{{ $e->exists ? route('employees.show', $e) : route('employees.index') }}">Batal</a></div>
</form>
@endsection
