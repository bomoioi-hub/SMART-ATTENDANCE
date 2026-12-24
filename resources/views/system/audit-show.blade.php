@extends('layouts.app')
@section('title', 'Rincian audit')
@section('content')
@php $keys = array_unique([...array_keys($log->before ?? []), ...array_keys($log->after ?? [])]); $t = fn ($x) => is_array($x) ? json_encode($x, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ($x === null ? '–' : (is_bool($x) ? ($x ? 'ya' : 'tidak') : $x)); @endphp
<x-head :title="$log->event" :sub="$log->created_at->translatedFormat('l, j F Y H:i:s')" />
<div class="stack"><section class="panel"><dl class="dl"><dt>Pengguna</dt><dd>{{ $log->user_name ?? '–' }}</dd><dt>Objek</dt><dd>{{ $log->auditable_type ? class_basename($log->auditable_type).' #'.$log->auditable_id : '–' }}</dd><dt>Alasan</dt><dd>{{ $log->reason ?? '–' }}</dd><dt>Alamat IP</dt><dd class="mono">{{ $log->ip_address }}</dd><dt>Peramban</dt><dd class="fw-normal">{{ $log->user_agent }}</dd></dl></section>
@if ($keys)<section class="panel flush"><table class="table"><thead><tr><th>Kolom</th><th>Sebelum</th><th>Sesudah</th></tr></thead><tbody>@foreach ($keys as $k)<tr><td class="mono">{{ $k }}</td><td class="text-break">{{ $t($log->before[$k] ?? null) }}</td><td class="text-break">{{ $t($log->after[$k] ?? null) }}</td></tr>@endforeach</tbody></table></section>@endif</div>
@endsection
