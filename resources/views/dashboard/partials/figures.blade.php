@php
    $link = fn ($s) => route('monitor.index', ['status' => $s]);
    $fig = [
        ['present', 'Hadir', $link('hadir')], ['late', 'Terlambat', $link('terlambat')], ['absent', 'Belum atau tidak hadir', $link('belum')], ['not_out', 'Belum absen pulang', route('monitor.index')],
        ['sick', 'Sakit', $link('sakit')], ['permission', 'Izin', $link('izin')], ['leave', 'Cuti', $link('cuti')], ['travel', 'Dinas luar', $link('dinas_luar')], ['overtime', 'Lembur', route('monitor.index')], ['pending', 'Menunggu verifikasi', $link('menunggu_verifikasi')],
    ];
@endphp
<div data-live="{{ route('dashboard.live') }}" class="stack">
    <div class="figures">
        <div><b data-k="rate">{{ $today['rate'] === null ? '–' : str_replace('.', ',', $today['rate']).'%' }}</b><span>Kehadiran hari ini</span></div>
        <div><b>{{ $discipline === null ? '–' : str_replace('.', ',', $discipline) }}</b><span>Skor disiplin bulan ini</span></div>
        <a href="{{ route('employees.index') }}"><b data-k="active">{{ $today['active'] }}</b><span>{{ $people }}</span></a>
        <div><b data-k="scheduled">{{ $today['scheduled'] }}</b><span>Terjadwal hari ini</span></div>
        <a href="{{ route('anomalies.index', ['status' => 'open']) }}"><b>{{ $openAnomalies }}</b><span>Anomali belum selesai</span></a>
    </div>
    <div class="figures">@foreach ($fig as [$k, $l, $url])<a href="{{ $url }}"><b data-k="{{ $k }}">{{ $today[$k] }}</b><span>{{ $l }}</span></a>@endforeach</div>
</div>
