@php
    $hex = ltrim($inst->primary_color ?: '#0b6e4f', '#');
    [$r, $g, $b] = array_map('hexdec', str_split($hex, 2));
    $onBrand = ($r * 299 + $g * 587 + $b * 114) / 1000 > 150 ? '#10201a' : '#fff';
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="{{ $inst->primary_color }}">
    <title>@hasSection('title')@yield('title') · @endif{{ $inst->app_name }}</title>
    <link rel="icon" href="{{ route('brand', 'favicon') }}?v={{ $inst->updated_at?->timestamp }}">
    <link rel="apple-touch-icon" href="/icons/icon-192.png">
    <link rel="manifest" href="{{ route('manifest') }}">
    <link rel="stylesheet" href="{{ $v('vendor/bootstrap/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ $v('vendor/icons/bootstrap-icons.min.css') }}">
    @stack('styles')
    <link rel="stylesheet" href="{{ $v('css/app.css') }}">
    <style>:root,[data-bs-theme=light],[data-bs-theme=dark]{--brand:#{{ $hex }};--brand-ink:{{ $onBrand }}}</style>
    <script src="{{ $v('js/theme.js') }}"></script>
</head>
<body data-now="{{ now()->getTimestampMs() }}" data-tz="{{ config('app.timezone') }}">
    @yield('body')
    <script src="{{ $v('vendor/bootstrap/bootstrap.bundle.min.js') }}" defer></script>
    <script src="{{ $v('js/app.js') }}" defer></script>
    @stack('scripts')
</body>
</html>
