@props(['e' => null, 'name' => '', 'lg' => false])
@php $n = $e?->name ?? $name; @endphp
@if ($e?->profile?->photo_path)
    <img src="{{ route('photo', $e) }}?v={{ $e->profile->updated_at?->timestamp }}" alt="" @class(['avatar', 'lg' => $lg]) loading="lazy">
@else
    <span @class(['avatar', 'lg' => $lg]) aria-hidden="true">{{ collect(explode(' ', $n))->filter()->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode('') }}</span>
@endif
