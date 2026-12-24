<?php

namespace App\Http\Controllers;

use App\Models\PrivacyConsent;
use App\Models\PrivacyRequest;
use App\Notifications\SystemNotice;
use App\Services\Ai\BiometricVault;
use App\Services\AuditLogger;
use App\Services\Notify\Notifier;
use Illuminate\Http\Request;

class PrivacyController extends Controller
{
    public const TYPES = ['objection' => 'Keberatan atas pemrosesan', 'access' => 'Meminta salinan data', 'rectification' => 'Perbaikan data', 'erasure' => 'Penghapusan data'];

    public function index(Request $request)
    {
        $u = $request->user();

        return view('privacy.index', [
            'consents' => ['biometric' => $u->hasConsent('biometric'), 'location' => $u->hasConsent('location')],
            'requests' => PrivacyRequest::where('user_id', $u->id)->latest()->get(), 'types' => self::TYPES,
        ]);
    }

    public function consent(Request $request)
    {
        $request->validate(['biometric' => 'accepted', 'location' => 'accepted'], ['accepted' => 'Centang persetujuan ini bila Anda setuju.']);
        foreach (['biometric', 'location'] as $purpose) {
            if (! $request->user()->hasConsent($purpose)) {
                PrivacyConsent::create(['user_id' => $request->user()->id, 'purpose' => $purpose, 'policy_version' => config('attendance.privacy_policy_version'), 'granted_at' => now(), 'ip_address' => $request->ip()]);
            }
        }
        AuditLogger::log('privacy.consent_granted', $request->user(), [], ['version' => config('attendance.privacy_policy_version')]);

        return redirect()->intended(route('privacy.index'))->with('success', 'Persetujuan dicatat.');
    }

    /** Menarik persetujuan menghapus template wajah seketika; pegawai beralih ke jalur verifikasi manual. */
    public function withdraw(Request $request, BiometricVault $vault)
    {
        $u = $request->user();
        PrivacyConsent::where('user_id', $u->id)->whereNull('withdrawn_at')->update(['withdrawn_at' => now()]);
        if ($u->employee) {
            $vault->purge($u->employee);
            $u->employee->update(['face_status' => 'none']);
        }
        AuditLogger::log('privacy.consent_withdrawn', $u);

        return back()->with('success', 'Persetujuan ditarik dan template wajah Anda sudah dihapus. Gunakan verifikasi manual untuk absensi.');
    }

    public function store(Request $request, Notifier $notifier)
    {
        $d = $request->validate(['type' => 'required|in:'.implode(',', array_keys(self::TYPES)), 'message' => 'required|string|min:10|max:3000']);
        PrivacyRequest::create($d + ['user_id' => $request->user()->id]);
        $notifier->toPermission('privacy.manage', new SystemNotice('Permintaan data pribadi', $request->user()->name.': '.self::TYPES[$d['type']].'.', route('privacy.requests'), 'privacy'));

        return back()->with('success', 'Permintaan dikirim kepada pengelola data.');
    }

    public function requests()
    {
        return view('privacy.requests', ['rows' => PrivacyRequest::with('user', 'handler')->orderByRaw("status = 'open' desc")->latest()->paginate(20), 'types' => self::TYPES]);
    }

    public function handle(Request $request, PrivacyRequest $privacyRequest, Notifier $notifier)
    {
        $d = $request->validate(['status' => 'required|in:resolved,declined', 'response' => 'required|string|min:5|max:3000']);
        $privacyRequest->update($d + ['handled_by' => $request->user()->id, 'handled_at' => now()]);
        AuditLogger::log('privacy.request_handled', $privacyRequest, [], ['status' => $d['status']]);
        $notifier->send($privacyRequest->user, new SystemNotice('Permintaan data pribadi ditanggapi', $d['response'], route('privacy.index'), 'privacy'));

        return back()->with('success', 'Tanggapan dikirim.');
    }
}
