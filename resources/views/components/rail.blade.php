{{-- Rel waktu: jadwal dan absen pada satu garis 24 jam (atau dua hari untuk shift malam). --}}
@props(['day', 'in' => null, 'out' => null, 'late' => false, 'mini' => false, 'now' => false])
@php
    $date = $day->date->copy()->startOfDay();
    $cross = $day->isWork() && ! $day->end->isSameDay($day->start);
    $from = $mini ? $date->copy()->addHours($cross ? 12 : 5) : $date->copy()->addHours($cross ? 14 : 5);
    $span = ($cross ? 24 : 17) * 60;
    $x = fn ($t) => max(0, min(100, $from->diffInMinutes($t, false) / $span * 100));
    $label = ($day->isWork() ? 'Jadwal '.$day->hours() : $day->name).($in ? ', masuk '.$in->format('H.i') : '').($out ? ', pulang '.$out->format('H.i') : '');
    $end = $out ?? ($in && $now && now()->gt($in) ? now() : null);
@endphp
<div @class(['rail', 'mini' => $mini]) @if (! $mini) role="img" aria-label="{{ $label }}" @endif>
    <span class="track"></span>
    @if ($day->isWork())<span class="plan" style="left:{{ $x($day->start) }}%;width:{{ $x($day->end) - $x($day->start) }}%"></span>@endif
    @if ($in && $end)<span @class(['done', 'late' => $late]) style="left:{{ $x($in) }}%;width:{{ max(.8, $x($end) - $x($in)) }}%"></span>@endif
    @unless ($mini)
        @if ($in)<span class="tick" style="left:{{ $x($in) }}%"><b>{{ $in->format('H.i') }}</b></span>@endif
        @if ($out)<span class="tick" style="left:{{ $x($out) }}%"><b>{{ $out->format('H.i') }}</b></span>@endif
        @if ($now && ! $out && now()->between($from, $from->copy()->addMinutes($span)))<span class="now" style="left:{{ $x(now()) }}%"></span>@endif
        @for ($h = $from->copy()->addHour(); $h->lt($from->copy()->addMinutes($span)); $h->addHours(3))<span class="hrs" style="left:{{ $x($h) }}%">{{ $h->format('H') }}</span>@endfor
    @endunless
</div>
