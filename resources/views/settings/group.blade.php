@extends('layouts.app')
@section('title', $def['label'])
@section('content')
<x-head title="Pengaturan" />
<section class="panel flush" style="max-width:940px"><div class="tabs">@foreach (config('attendance.settings') as $k => $g)@can($g['permission'])<a @class(['on' => $k === $group]) href="{{ route('settings.edit', $k) }}">{{ $g['label'] }}</a>@endcan @endforeach</div>
<form class="p-3 p-md-4" method="post" action="{{ route('settings.update', $group) }}">@csrf @method('PUT')<div class="d-grid gap-3">@foreach ($def['items'] as $key => $x)<x-field :name="str_replace('.', '__', $key)" :label="$x[0]" :type="$x[1]" :value="setting($key)" :options="$x[5] ?? []" :help="$x[4]" />@endforeach<hr class="my-1"><x-field name="change_reason" label="Alasan perubahan" help="Opsional, tersimpan di audit log." /></div><button class="btn btn-primary mt-4">Simpan pengaturan</button></form></section>
@endsection
