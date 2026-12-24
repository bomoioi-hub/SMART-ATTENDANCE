@extends('layouts.base')
@section('title', $title)
@section('body')
<div class="d-grid min-vh-100 p-3 text-center" style="place-items:center"><div style="max-width:46ch"><div class="today-clock mb-2">{{ $code }}</div><h1>{{ $title }}</h1><p class="text-muted-2">{{ $text }}</p><a class="btn btn-primary" href="/dashboard">Kembali ke dasbor</a></div></div>
@endsection
