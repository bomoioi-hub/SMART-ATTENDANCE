@props(['name', 'label', 'value' => null, 'items' => null, 'except' => null, 'help' => null, 'required' => false])
@php
    $multi = $items !== null;
    $old = old(rtrim($name, '[]'));
    if (! $multi && $old && (int) $old !== $value?->id) { $value = \App\Models\Employee::find($old); }
    $pid = 'p'.substr(md5($name.uniqid()), 0, 8);
@endphp
<div>
    <label class="form-label" for="{{ $pid }}">{{ $label }}</label>
    <div class="picker" data-url="{{ route('employees.options') }}" data-name="{{ $name }}" data-multi="{{ $multi ? 1 : 0 }}" @if ($except) data-except="{{ $except }}" @endif>
        <input type="text" id="{{ $pid }}" class="form-control" placeholder="Ketik nama atau NIP" autocomplete="off" value="{{ $multi ? '' : $value?->fullName() }}" data-text="{{ $multi ? '' : $value?->fullName() }}" @required($required && ! $multi)>
        @if ($multi)
            <div class="chips">@foreach ($items as $it)<span>{{ $it->fullName() }}<input type="hidden" name="{{ $name }}" value="{{ $it->id }}"><button type="button" aria-label="Hapus {{ $it->name }}">×</button></span>@endforeach</div>
        @else
            <input type="hidden" name="{{ $name }}" value="{{ $value?->id }}">
        @endif
    </div>
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
