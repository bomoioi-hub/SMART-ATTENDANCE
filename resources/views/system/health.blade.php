@extends('layouts.app')
@section('title', 'Kesehatan sistem')
@section('content')
<x-head title="Kesehatan sistem" :sub="'Versi '.config('attendance.version').', PHP '.$php.', Laravel '.$laravel" />
<section class="panel flush" style="max-width:900px"><table class="table"><tbody>@foreach ($checks as [$n, $ok, $d])<tr><td><b>{{ $n }}</b></td><td><span class="tag {{ $ok ? 'ok' : 'warn' }}">{{ $ok ? 'Baik' : 'Perlu perhatian' }}</span></td><td class="text-muted-2 text-break">{{ $d }}</td></tr>@endforeach</tbody></table></section>
@endsection
