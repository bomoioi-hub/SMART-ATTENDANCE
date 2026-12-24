@foreach (['success' => 'check-circle', 'warning' => 'exclamation-circle', 'error' => 'x-octagon'] as $k => $icon)
    @if (session($k))
        <div class="alert alert-{{ $k === 'error' ? 'danger' : $k }}" role="status"><i class="bi bi-{{ $icon }}"></i><span>{{ session($k) }}</span></div>
    @endif
@endforeach
@if (session('temp_password'))
    <div class="alert alert-info" role="status"><i class="bi bi-key"></i><span>Kata sandi sementara: <b class="mono">{{ session('temp_password') }}</b>. Sampaikan langsung kepada pemilik akun; kata sandi ini hanya ditampilkan sekali dan wajib diganti saat masuk.</span></div>
@endif
@if ($errors->any())
    <div class="alert alert-danger" role="alert"><i class="bi bi-x-octagon"></i><div>@foreach (array_slice(array_unique($errors->all()), 0, 12) as $e)<div>{{ $e }}</div>@endforeach</div></div>
@endif
