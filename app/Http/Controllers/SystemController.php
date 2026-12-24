<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BackupHistory;
use App\Services\Ai\AiClient;
use App\Services\License\LicenseService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SystemController extends Controller
{
    public function audit(Request $request)
    {
        $f = $request->validate(['event' => 'nullable|string|max:60', 'user' => 'nullable|string|max:100', 'from' => 'nullable|date', 'until' => 'nullable|date']);
        $rows = AuditLog::when($f['event'] ?? null, fn ($q, $v) => $q->where('event', 'like', addcslashes($v, '%_\\').'%'))->when($f['user'] ?? null, fn ($q, $v) => $q->where('user_name', 'like', '%'.addcslashes($v, '%_\\').'%'))
            ->when($f['from'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '>=', $v))->when($f['until'] ?? null, fn ($q, $v) => $q->whereDate('created_at', '<=', $v))->latest('id')->paginate(30)->withQueryString();

        return view('system.audit', ['rows' => $rows]);
    }

    public function auditShow(AuditLog $log)
    {
        return view('system.audit-show', ['log' => $log]);
    }

    public function health(AiClient $ai, LicenseService $license)
    {
        $t = microtime(true);
        $version = DB::selectOne('select version() as v')->v;
        $ms = (int) ((microtime(true) - $t) * 1000);
        $free = @disk_free_space(storage_path()) ?: 0;
        $beat = cache('scheduler_heartbeat');
        $backup = BackupHistory::where('status', 'success')->where('type', '!=', 'restore')->latest('id')->first();
        $s = $ai->status();
        $bio = strlen((string) base64_decode(str_replace('base64:', '', (string) config('attendance.biometric_key')))) === 32;

        return view('system.health', ['checks' => [
            ['AI service', $s['ok'], $s['ok'] ? "{$s['latency']} ms · {$s['data']['model_version']}" : $s['message']],
            ['Database', true, "$version · $ms ms"],
            ['Penjadwal tugas', $beat && now()->diffInMinutes($beat, true) < 5, $beat ? 'Terakhir berjalan '.now()->parse($beat)->diffForHumans() : 'Belum pernah berjalan. Pasang lewat scripts\\windows\\install-scheduler.bat.'],
            ['Lisensi', $license->isWritable(), ['full' => 'Versi penuh', 'trial' => 'Trial, sisa '.$license->daysLeft().' hari', 'expired' => 'Trial berakhir', 'invalid' => 'Integritas data lisensi gagal', 'none' => 'Belum ada'][$license->status()]],
            ['Kunci biometrik', $bio, $bio ? 'Terpasang' : 'BIOMETRIC_KEY belum diisi'],
            ['Koneksi aman (HTTPS)', request()->isSecure() || in_array(request()->getHost(), ['localhost', '127.0.0.1'], true), request()->isSecure() ? 'HTTPS aktif' : 'Kamera dan GPS hanya berfungsi di localhost atau HTTPS'],
            ['Ruang disk', $free > 1e9, file_size_text($free).' tersisa'],
            ['Backup terakhir', $backup && $backup->created_at->gt(now()->subDays(7)), $backup ? $backup->created_at->diffForHumans().' · '.file_size_text($backup->size) : 'Belum pernah dibuat'],
            ['Mode debug', ! config('app.debug'), config('app.debug') ? 'APP_DEBUG aktif. Matikan di production.' : 'Nonaktif'],
        ], 'php' => PHP_VERSION, 'laravel' => app()->version()]);
    }
}
