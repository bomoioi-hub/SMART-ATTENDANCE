@props(['name', 'label', 'type' => 'text', 'value' => null, 'options' => [], 'help' => null, 'required' => false, 'wide' => false])
@php
    $id = 'f-'.str_replace(['[', ']', '.'], '-', $name);
    $val = $type === 'password' || $type === 'file' ? null : old($name, $value);
    if ($val instanceof \DateTimeInterface) { $val = $val->format('Y-m-d'); }
    if ($type === 'time' && is_string($val)) { $val = substr($val, 0, 5); }
    $bad = $errors->has($name) ? 'is-invalid' : '';
@endphp
<div @class(['wide' => $wide || in_array($type, ['textarea', 'formula', 'params'], true)])>
    @if ($type === 'boolean')
        <div class="form-check form-switch pt-md-4 mt-md-1">
            <input type="hidden" name="{{ $name }}" value="0">
            <input class="form-check-input" type="checkbox" role="switch" id="{{ $id }}" name="{{ $name }}" value="1" @checked($val)>
            <label class="form-check-label fw-semibold" for="{{ $id }}">{{ $label }}</label>
        </div>
    @elseif ($type === 'weekdays')
        <span class="form-label d-block">{{ $label }}</span>
        <div class="days">@foreach (\App\Services\Master\MasterRegistry::WEEKDAYS as $k => $d)<label><input type="checkbox" name="{{ $name }}[]" value="{{ $k }}" @checked(in_array($k, array_map('intval', (array) $val), true))><span>{{ $d }}</span></label>@endforeach</div>
    @else
        <label class="form-label" for="{{ $id }}">{{ $label }}@if ($required) <span class="text-danger" aria-hidden="true">*</span>@endif</label>
        @if ($type === 'select')
            <select class="form-select {{ $bad }}" id="{{ $id }}" name="{{ $name }}" @required($required)>
                @foreach ($options as $k => $o)<option value="{{ $k }}" @selected((string) $val === (string) $k)>{{ $o }}</option>@endforeach
            </select>
        @elseif ($type === 'textarea')
            <textarea class="form-control {{ $bad }}" id="{{ $id }}" name="{{ $name }}" rows="3" @required($required)>{{ $val }}</textarea>
        @elseif ($type === 'formula')
            <textarea class="form-control mono {{ $bad }}" id="{{ $id }}" name="{{ $name }}" rows="3" spellcheck="false" @required($required)>{{ $val }}</textarea>
            <details class="form-text"><summary>Variabel dan fungsi yang tersedia</summary><div class="mt-1">@foreach (\App\Services\Metrics\AttendanceMetrics::VARIABLES as $k => $d)<div><code>{{ $k }}</code> {{ $d }}</div>@endforeach<div class="mt-1">Fungsi: <code>min max round floor ceil abs</code>. Syarat: <code>kondisi ? nilai_a : nilai_b</code>.</div></div></details>
        @elseif ($type === 'params')
            <textarea class="form-control mono {{ $bad }}" id="{{ $id }}" name="{{ $name }}" rows="4" spellcheck="false">{{ is_array($val) ? collect($val)->map(fn ($x, $k) => "$k = $x")->implode("\n") : $val }}</textarea>
        @elseif ($type === 'color')
            <input class="form-control form-control-color" type="color" id="{{ $id }}" name="{{ $name }}" value="{{ $val ?: '#0b6e4f' }}">
        @else
            <input class="form-control {{ $bad }}" type="{{ $type === 'decimal' ? 'number' : $type }}" id="{{ $id }}" name="{{ $name }}" value="{{ $val }}" @if ($type === 'decimal') step="any" @endif @required($required) {{ $attributes }}>
        @endif
    @endif
    @if ($help)<div class="form-text">{{ $help }}</div>@endif
</div>
