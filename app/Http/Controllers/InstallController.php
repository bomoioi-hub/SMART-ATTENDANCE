<?php

namespace App\Http\Controllers;

use App\Models\Institution;
use App\Models\User;
use App\Services\License\LicenseService;
use App\Services\SettingStore;
use App\Services\System\Installer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

class InstallController extends Controller
{
    /** Delapan tahap wizard. Data sementara disimpan di sesi (berkas), bukan database. */
    public const STEPS = [1 => 'Selamat datang', 2 => 'Pemeriksaan sistem', 3 => 'Database', 4 => 'Migrasi', 5 => 'Institusi', 6 => 'Lisensi', 7 => 'Super Admin', 8 => 'Selesai'];

    public function __construct(private readonly Installer $installer) {}

    public function show(int $step = 1)
    {
        abort_unless(isset(self::STEPS[$step]), 404);
        $reached = $this->reached();
        if ($step > $reached) {
            return redirect()->route('install.show', $reached);
        }

        return view('install.wizard', [
            'step' => $step, 'steps' => self::STEPS, 'reached' => $reached,
            'requirements' => $step === 2 ? $this->installer->requirements() : [],
            'institution' => $step >= 5 ? Institution::first() : null,
        ]);
    }

    public function store(Request $request, int $step, LicenseService $license)
    {
        abort_if($step > $this->reached(), 403);
        switch ($step) {
            case 1:
                break;
            case 2:
                if (! $this->installer->requirementsPass()) {
                    return back()->with('error', 'Masih ada persyaratan wajib yang belum terpenuhi.');
                }
                break;
            case 3:
                $db = $request->validate([
                    'host' => 'required|string|max:255|regex:/^[A-Za-z0-9.:_-]+$/', 'port' => 'required|integer|between:1,65535',
                    'database' => 'required|string|max:64|regex:/^[A-Za-z0-9_]+$/', 'username' => 'required|string|max:80', 'password' => 'nullable|string|max:255',
                ]);
                if ($error = $this->installer->configureDatabase($db)) {
                    return back()->withInput($request->except('password'))->with('error', $error);
                }
                break;
            case 4:
                if (! $this->installer->databaseReady()) {
                    return redirect()->route('install.show', 3)->with('error', 'Database belum dapat dihubungi. Periksa konfigurasinya.');
                }
                $this->installer->migrate();
                break;
            case 5:
                $data = $request->validate(['name' => 'required|string|max:255', 'address' => 'nullable|string|max:1000', 'city' => 'nullable|string|max:100', 'phone' => 'nullable|string|max:50', 'email' => 'nullable|email|max:255']);
                Institution::first() ? Institution::first()->update($data) : Institution::create($data);
                app(SettingStore::class)->forget();
                break;
            case 6:
                $request->validate(['license_key' => 'nullable|string|max:2000']);
                $license->initialize();
                if (filled($request->input('license_key'))) {
                    try {
                        $license->activate($request->input('license_key'));
                    } catch (RuntimeException $e) {
                        return back()->withErrors(['license_key' => $e->getMessage()]);
                    }
                }
                break;
            case 7:
                $data = $request->validate([
                    'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users', 'username' => 'required|alpha_dash|max:60|unique:users',
                    'password' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
                ]);
                DB::transaction(function () use ($data) {
                    User::create($data)->assignRole('super-admin');
                });
                $this->installer->finish();
                $request->session()->forget('install_step');

                return redirect()->route('login')->with('success', 'Instalasi selesai. Silakan masuk dengan akun Super Admin yang baru dibuat.');
        }
        $request->session()->put('install_step', max($this->reached(), $step + 1));

        return redirect()->route('install.show', $step + 1);
    }

    /** Tahap terjauh yang boleh dibuka, dibatasi oleh keadaan nyata sistem. */
    private function reached(): int
    {
        $step = (int) session('install_step', 1);
        if ($step >= 4 && ! $this->installer->databaseReady()) {
            return 3;
        }
        if ($step >= 5 && ! $this->installer->migrated()) {
            return 4;
        }
        if ($step >= 6 && ! Institution::exists()) {
            return 5;
        }

        return min($step, 7);
    }
}
