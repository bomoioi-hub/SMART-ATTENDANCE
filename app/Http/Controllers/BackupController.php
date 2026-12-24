<?php

namespace App\Http\Controllers;

use App\Models\BackupHistory;
use App\Services\AuditLogger;
use App\Services\System\BackupService;
use Illuminate\Http\Request;
use Throwable;

class BackupController extends Controller
{
    public function __construct(private readonly BackupService $service) {}

    public function index()
    {
        return view('backup.index', ['rows' => BackupHistory::with('author')->latest('id')->paginate(20)]);
    }

    public function store()
    {
        try {
            $b = $this->service->create();
        } catch (Throwable $e) {
            return back()->with('error', 'Backup gagal: '.$e->getMessage());
        }

        return back()->with('success', "Backup {$b->filename} selesai dibuat.");
    }

    public function download(BackupHistory $backup)
    {
        AuditLogger::log('backup.downloaded', $backup);

        return response()->download($this->service->path($backup));
    }

    public function restore(Request $request, BackupHistory $backup)
    {
        $request->validate(['current_password' => 'required|current_password', 'confirmation' => 'required|in:PULIHKAN'], ['confirmation.in' => 'Ketik PULIHKAN dengan huruf besar untuk melanjutkan.']);
        try {
            $this->service->restore($backup);
        } catch (Throwable $e) {
            return back()->with('error', 'Restore gagal: '.$e->getMessage());
        }

        return redirect()->route('backup.index')->with('success', 'Database dipulihkan. Backup keadaan sebelumnya sudah dibuat otomatis.');
    }
}
