@extends('layouts.app')
@section('title', 'Peran')
@section('content')
<x-head title="Peran dan hak akses" sub="Buat peran baru untuk kebutuhan khusus, misalnya operator lokasi atau verifikator absensi."><a class="btn btn-primary" href="{{ route('roles.create') }}"><i class="bi bi-plus-lg"></i>Tambah peran</a></x-head>
<section class="panel flush"><div class="table-responsive"><table class="table"><thead><tr><th>Peran</th><th class="n">Pengguna</th><th class="n">Hak akses</th><th></th></tr></thead><tbody>@foreach ($rows as $r)<tr><td><a class="row-link" href="{{ route('roles.edit', $r) }}">{{ $r->label ?: $r->name }}</a> @if ($r->is_system)<span class="tag">Bawaan</span>@endif<br><small>{{ $r->description }}</small></td><td class="n">{{ $r->users_count }}</td><td class="n">{{ $r->permissions_count }}</td><td class="text-end">@unless ($r->is_system)<form method="post" action="{{ route('roles.destroy', $r) }}" data-confirm="Hapus peran {{ $r->label }}?">@csrf @method('DELETE')<button class="icon-btn" aria-label="Hapus {{ $r->label }}"><i class="bi bi-trash"></i></button></form>@endunless</td></tr>@endforeach</tbody></table></div></section>
@endsection
