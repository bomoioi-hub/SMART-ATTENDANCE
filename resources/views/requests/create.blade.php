@extends('layouts.app')
@section('title', 'Buat pengajuan')
@section('content')
@php use App\Services\Approval\RequestTypes; @endphp
<x-head title="Buat pengajuan" />
<section class="panel flush" style="max-width:860px">
    <div class="tabs">@foreach (RequestTypes::LABELS as $k => $l)<a @class(['on' => $k === $type]) href="{{ route('requests.create', $k) }}">{{ $l }}</a>@endforeach</div>
    <form method="post" action="{{ route('requests.store', $type) }}" enctype="multipart/form-data" class="p-3 p-md-4">@csrf
        <dl class="dl mb-4"><dt>Pegawai</dt><dd>{{ $e->fullName() }}</dd><dt>Diputuskan pertama oleh</dt><dd>{{ $e->supervisor?->fullName() ?? 'Admin kepegawaian (atasan langsung belum ditetapkan)' }}</dd></dl>
        <div class="form-grid">@foreach ($fields as $name => $f)<x-field :name="$name" :label="$f[0]" :type="$f[1]" :options="$f[3] ?? []" :required="str_contains($f[2], 'required|') && ! str_contains($f[2], 'nullable')" :help="$name === 'document' ? 'PDF, JPG, atau PNG, maksimal 5 MB.' : null" />@endforeach</div>
        <div class="d-flex flex-wrap gap-2 mt-4"><button class="btn btn-primary" name="action" value="submit">Kirim pengajuan</button><button class="btn btn-line" name="action" value="draft">Simpan draft</button></div>
    </form>
</section>
@endsection
