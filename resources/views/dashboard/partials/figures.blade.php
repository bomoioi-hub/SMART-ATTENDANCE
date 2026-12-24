@php
    $koma = fn ($n) => str_replace('.', ',', (string) $n);
    $link = fn ($s) => route('monitor.index', ['status' => $s]);
    $u = auth()->user();
    // Pembanding: rata-rata hari kerja sebelumnya pada 30 hari terakhir.
    $past = $charts['trend']['daily']->where('date', '!=', today()->toDateString());
    $rest = [
        ['not_out', 'Belum absen pulang', route('monitor.index')], ['pending', 'Menunggu verifikasi', $link('menunggu_verifikasi')], ['sick', 'Sakit', $link('sakit')], ['permission', 'Izin', $link('izin')],
        ['leave', 'Cuti', $link('cuti')], ['travel', 'Dinas luar', $link('dinas_luar')], ['overtime', 'Lembur', route('monitor.index')],
    ];
@endphp
<div data-live="{{ route('dashboard.live') }}" class="stack">
    <div class="figures">
        <a href="{{ $link('hadir') }}"><b data-k="rate">{{ $today['rate'] === null ? '–' : $koma($today['rate']).'%' }}</b><span>Kehadiran hari ini</span><em><span data-k="present">{{ $today['present'] }}</span> dari <span data-k="scheduled">{{ $today['scheduled'] }}</span> terjadwal{{ $past->count() ? ', biasanya '.$koma(round($past->avg('rate'), 1)).'%' : '' }}</em></a>
        <a href="{{ $link('terlambat') }}"><b data-k="late">{{ $today['late'] }}</b><span>Terlambat hari ini</span><em>{{ $past->count() ? 'Rata-rata 30 hari: '.$koma(round($past->avg('late'), 1)).' per hari' : 'Belum ada pembanding' }}</em></a>
        <a href="{{ $link('belum') }}"><b data-k="absent">{{ $today['absent'] }}</b><span>Belum atau tidak hadir</span><em>Jam masuknya sudah lewat</em></a>
        <div><b>{{ $discipline === null ? '–' : $koma($discipline) }}</b><span>Skor disiplin bulan ini</span><em>Dari skala 100, <span data-k="active">{{ $today['active'] }}</span> {{ $people }}</em></div>
    </div>
    <div class="grid-2">
        <section class="panel">
            <h2>Kedatangan hari ini</h2>
            <div data-arrivals><p class="lede" hidden></p><svg class="arrivals" role="img" hidden></svg><div class="empty" hidden><b>Belum ada yang absen masuk hari ini</b>Sebaran jam kedatangan muncul setelah absen pertama tercatat.</div></div>
        </section>
        <section class="panel flush"><div class="panel-top"><h2>Rincian hari ini</h2><a class="small" href="{{ route('monitor.index') }}">Pemantauan harian</a></div>
            <ul class="tally">@foreach ($rest as [$k, $l, $url])<li><a href="{{ $url }}" @class(['nil' => ! $today[$k]])>{{ $l }}<b data-k="{{ $k }}">{{ $today[$k] }}</b></a></li>@endforeach
                @if ($u->can('anomalies.view'))<li><a href="{{ route('anomalies.index', ['status' => 'open']) }}" @class(['nil' => ! $openAnomalies])>Anomali belum selesai<b>{{ $openAnomalies }}</b></a></li>@endif</ul>
        </section>
    </div>
</div>
