<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\License\LicenseService;
use Illuminate\Http\Request;
use RuntimeException;

class LicenseController extends Controller
{
    public function __construct(private readonly LicenseService $license) {}

    public function index()
    {
        return view('license.index', ['row' => $this->license->current(), 'status' => $this->license->status(), 'left' => $this->license->daysLeft(), 'key_ready' => filled(config('attendance.license.key_hash')), 'token_ready' => filled(config('attendance.license.public_key'))]);
    }

    public function activate(Request $request)
    {
        $key = $request->validate(['license_key' => 'required|string|max:2000'])['license_key'];
        try {
            $this->license->activate($key);
        } catch (RuntimeException $e) {
            AuditLogger::log('license.activation_failed');

            return back()->withErrors(['license_key' => $e->getMessage()]);
        }

        return back()->with('success', 'Lisensi aktif. Aplikasi kini berjalan sebagai versi penuh.');
    }
}
