@props(['r'])
<span class="tag {{ $r->status === \App\Enums\DayStatus::OnTime ? 'quiet' : $r->status->tone() }}">{{ $r->status->label() }}</span>
@if ($r->out_status === 'pulang_awal')<span class="tag warn">Pulang lebih awal</span>@endif
@if ($r->overtime_minutes)<span class="tag info">Lembur {{ minutes_text($r->overtime_minutes) }}</span>@endif
@if ($r->is_corrected)<span class="tag info">Koreksi disetujui</span>@endif
