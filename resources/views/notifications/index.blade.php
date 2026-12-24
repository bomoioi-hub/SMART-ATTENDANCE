@extends('layouts.app')
@section('title', 'Notifikasi')
@section('content')
<x-head title="Notifikasi">@if (setting('notification.webpush') && config('attendance.webpush.public_key'))<button class="btn btn-line" hidden data-push-key="{{ config('attendance.webpush.public_key') }}" data-url="{{ route('profile.push') }}">Aktifkan di perangkat ini</button>@endif<form method="post" action="{{ route('notifications.read-all') }}">@csrf<button class="btn btn-line">Tandai semua dibaca</button></form></x-head>
<section class="panel flush">@if ($rows->isEmpty())<x-empty icon="bell" title="Belum ada notifikasi" />@else<table class="table"><tbody>@foreach ($rows as $n)<tr><td><a class="row-link" href="{{ route('notifications.open', $n->id) }}">{{ $n->data['title'] }}</a>@unless ($n->read_at) <span class="tag info">Baru</span>@endunless<br>{{ $n->data['body'] }}</td><td class="n"><small>{{ $n->created_at->diffForHumans() }}</small></td></tr>@endforeach</tbody></table><x-pager :rows="$rows" />@endif</section>
@endsection
