@php $h = $charts['heatmap']; $cols = $h['to'] - $h['from'] + 1; @endphp
<section class="panel"><h2>Jam absen masuk, 30 hari terakhir</h2>
    @if ($h['max'])
    <div style="overflow-x:auto"><div class="heat" style="grid-template-columns:36px repeat({{ $cols }},minmax(24px,1fr));min-width:{{ 40 + $cols * 27 }}px">
        <span></span>@for ($i = $h['from']; $i <= $h['to']; $i++)<span class="h">{{ sprintf('%02d', $i) }}</span>@endfor
        @foreach (\App\Services\Master\MasterRegistry::WEEKDAYS as $d => $n)<span class="h">{{ $n }}</span>@for ($i = $h['from']; $i <= $h['to']; $i++)@php $c = $h['grid'][$d][$i] ?? 0; $p = $h['max'] ? round(($c / $h['max']) ** .6 * 100) : 0; @endphp<span class="c" style="background:color-mix(in srgb,var(--brand) {{ $p }}%,var(--mute-bg));color:{{ $p > 55 ? 'var(--brand-ink)' : 'var(--ink-2)' }}" title="{{ $n }} pukul {{ $i }}: {{ $c }} absen masuk">{{ $c ?: '' }}</span>@endfor
        @endforeach
    </div></div>
    @else<x-empty icon="grid-3x3" title="Belum ada data" />@endif
</section>
