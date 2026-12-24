@extends('layouts.app')
@section('title', 'Struktur organisasi')
@section('content')
<x-head title="Struktur organisasi" sub="Disusun dari atasan langsung setiap pegawai aktif. Klik sebuah kotak untuk membuka atau menutup bawahannya." />
<section class="panel"><div class="org">@if ($tree)<ul>@foreach ($tree as $n)@include('employees.partials.node', ['n' => $n, 'depth' => 0])@endforeach</ul>@else<x-empty icon="diagram-3" title="Belum ada pegawai" />@endif</div></section>
@endsection
