@extends('layouts.app')
@section('title', 'Riwayat absensi')
@section('content')
<x-head title="Riwayat absensi" :sub="$month->translatedFormat('F Y')">
    <a class="btn btn-line" href="{{ route('reports.personal', ['month' => $month->format('Y-m')]) }}"><i class="bi bi-file-earmark-pdf"></i>Unduh PDF</a><a class="btn btn-line" href="{{ route('reports.personal', ['month' => $month->format('Y-m'), 'format' => 'xlsx']) }}"><i class="bi bi-file-earmark-excel"></i>Excel</a><a class="btn btn-primary" href="{{ route('requests.create', 'correction') }}">Ajukan koreksi</a>
</x-head>
<section class="panel flush">
    <form class="filters"><label class="form-label m-0" for="m">Bulan</label><input class="form-control" id="m" type="month" name="month" value="{{ $month->format('Y-m') }}" max="{{ now()->format('Y-m') }}" data-autosubmit></form>
    @if ($rows->isEmpty())<x-empty icon="calendar3" title="Belum ada absensi pada bulan ini" />@else
    <div class="table-responsive"><table class="table"><thead><tr><th>Tanggal</th><th>Jadwal</th><th class="n">Masuk</th><th class="n">Pulang</th><th class="n">Terlambat</th><th class="n">Jam kerja</th><th>Status</th><th>Bukti</th></tr></thead><tbody>
    @foreach ($rows as $r)<tr><td>{{ $r->work_date->translatedFormat('D, j M') }}</td><td><small>{{ $r->scheduled_in ? $r->scheduled_in->format('H.i').'–'.$r->scheduled_out->format('H.i') : $r->schedule_name }}</small></td><td class="n">{{ $r->check_in_at?->format('H.i') ?? '–' }}</td><td class="n">{{ $r->check_out_at?->format('H.i') ?? '–' }}</td><td class="n">{{ $r->late_minutes ? minutes_text($r->late_minutes) : '–' }}</td><td class="n">{{ $r->work_minutes ? minutes_text($r->work_minutes) : '–' }}</td><td><x-status :r="$r" /></td><td>@foreach ($r->events as $ev)<a class="small me-1" href="{{ route('attendance.receipt', $ev) }}">{{ str_replace('Absen ', '', $ev->typeLabel()) }}</a>@endforeach</td></tr>@endforeach
    </tbody></table></div>@endif
</section>
@endsection
