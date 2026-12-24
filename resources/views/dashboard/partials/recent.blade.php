<section class="panel flush"><div class="panel-top"><h2>Absensi terbaru</h2><a class="small" href="{{ route('monitor.map') }}">Lihat di peta</a></div>
    @if ($recent->isEmpty())<x-empty title="Belum ada absensi" />@else
    <table class="table"><tbody>@foreach ($recent as $ev)<tr><td><div class="fw-semibold">{{ $ev->employee->name }}</div><small>{{ $ev->employee->unit?->name }}</small></td><td>{{ $ev->typeLabel() }}<br><small>{{ $ev->polygon?->name }}</small></td><td class="n">{{ $ev->occurred_at->format('H.i') }}<br><small>{{ $ev->occurred_at->isToday() ? 'hari ini' : $ev->occurred_at->translatedFormat('j M') }}</small></td></tr>@endforeach</tbody></table>@endif
</section>
