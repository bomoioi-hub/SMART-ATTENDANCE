@extends('layouts.app')
@section('title', 'Data pegawai')
@section('content')
<x-head title="Data pegawai" :sub="number_format($rows->total(), 0, ',', '.').' orang sesuai filter'">
    @can('employees.import')<a class="btn btn-line" href="{{ route('employees.export') }}"><i class="bi bi-download"></i>Ekspor</a><a class="btn btn-line" href="{{ route('employees.import') }}"><i class="bi bi-upload"></i>Impor Excel</a>@endcan
    @can('employees.manage')<a class="btn btn-primary" href="{{ route('employees.create') }}"><i class="bi bi-person-plus"></i>Tambah pegawai</a>@endcan
</x-head>
<section class="panel flush">
    <form class="filters"><input class="form-control" type="search" name="q" value="{{ request('q') }}" placeholder="Cari nama, NIP, atau email" aria-label="Cari">
        <select class="form-select" name="unit" aria-label="Unit" data-autosubmit><option value="">Semua unit</option>@foreach ($units as $k => $n)<option value="{{ $k }}" @selected(request('unit') == $k)>{{ $n }}</option>@endforeach</select>
        <select class="form-select" name="type" aria-label="Jenis" data-autosubmit><option value="">Semua jenis</option>@foreach ($types as $k => $n)<option value="{{ $k }}" @selected(request('type') == $k)>{{ $n }}</option>@endforeach</select>
        <select class="form-select" name="status" aria-label="Status" data-autosubmit>@foreach (['active' => 'Aktif', 'inactive' => 'Nonaktif', 'deleted' => 'Dihapus'] as $k => $n)<option value="{{ $k }}" @selected(request('status', 'active') === $k)>{{ $n }}</option>@endforeach</select>
        <select class="form-select" name="face" aria-label="Registrasi wajah" data-autosubmit><option value="">Semua status wajah</option><option value="enrolled" @selected(request('face') === 'enrolled')>Wajah terdaftar</option><option value="none" @selected(request('face') === 'none')>Wajah belum terdaftar</option></select></form>
    @if ($rows->isEmpty())<x-empty icon="people" title="Tidak ada pegawai yang cocok">Ubah filter atau tambahkan pegawai baru.</x-empty>@else
    <div class="table-responsive"><table class="table"><thead><tr><th>Nama</th><th>Jabatan dan unit</th><th>Atasan langsung</th><th>Jenis</th><th>Peran</th><th>Wajah</th></tr></thead><tbody>
    @foreach ($rows as $e)<tr><td><div class="who"><x-avatar :e="$e" /><div>@if ($e->trashed()){{ $e->fullName() }}@else<a class="row-link" href="{{ route('employees.show', $e) }}">{{ $e->fullName() }}</a>@endif<br><small class="num">{{ $e->nip ?? $e->employee_number }}</small></div></div></td><td>{{ $e->position?->name ?? '–' }}<br><small>{{ $e->unit?->name }}</small></td><td>{{ $e->supervisor?->fullName() ?? '–' }}</td><td>{{ $e->type?->name ?? '–' }}</td><td>{{ $e->user?->roleLabel() ?? 'Tanpa akun' }}</td><td>@if ($e->trashed())<form method="post" action="{{ route('employees.restore', $e->id) }}">@csrf<button class="btn btn-sm btn-line">Pulihkan</button></form>@else<span class="tag {{ $e->face_status === 'enrolled' ? 'quiet' : '' }}">{{ $e->face_status === 'enrolled' ? 'Terdaftar' : 'Belum' }}</span>@endif</td></tr>@endforeach
    </tbody></table></div><x-pager :rows="$rows" />@endif
</section>
@endsection
