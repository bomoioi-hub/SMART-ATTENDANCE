<section class="panel">
    <div class="panel-top"><h2>Tren kehadiran</h2><div class="btn-group" role="group" aria-label="Rentang">@foreach (['daily' => 'Harian', 'weekly' => 'Mingguan', 'monthly' => 'Bulanan', 'yearly' => 'Tahunan'] as $k => $l)<button type="button" class="btn btn-sm {{ $k === 'daily' ? 'btn-primary' : 'btn-line' }}" data-period="{{ $k }}" aria-pressed="{{ $k === 'daily' ? 'true' : 'false' }}">{{ $l }}</button>@endforeach</div></div>
    @if (count($charts['trend']['yearly']))
        <div class="chart"><canvas id="c-rate" role="img" aria-label="Grafik persentase kehadiran"></canvas></div>
        <div class="grid-eq mt-3"><div><h3>Keterlambatan</h3><div class="chart" style="height:160px"><canvas id="c-late" role="img" aria-label="Grafik jumlah terlambat"></canvas></div></div><div><h3>Ketidakhadiran tanpa keterangan</h3><div class="chart" style="height:160px"><canvas id="c-absent" role="img" aria-label="Grafik jumlah alpa"></canvas></div></div></div>
    @else
        <x-empty icon="graph-up" title="Belum ada data kehadiran">Grafik muncul setelah absensi pertama tercatat.</x-empty>
    @endif
</section>
