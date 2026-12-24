<?php

namespace App\Console\Commands;

use App\Models\AttendanceEvent;
use App\Models\AttendanceVerification;
use App\Models\Employee;
use App\Models\LivenessChallenge;
use App\Services\Ai\BiometricVault;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

class Purge extends Command
{
    protected $signature = 'attendance:purge';

    protected $description = 'Menerapkan kebijakan retensi data pribadi';

    public function handle(BiometricVault $vault): int
    {
        $location = AttendanceEvent::where('occurred_at', '<', now()->subDays((int) setting('security.retention_location_days')))
            ->where(fn ($q) => $q->whereNotNull('latitude')->orWhereNotNull('ip_address')->orWhereNotNull('user_agent'))
            ->update(['latitude' => null, 'longitude' => null, 'accuracy' => null, 'ip_address' => null, 'user_agent' => null]);
        $limit = now()->subDays((int) setting('security.retention_verification_days'));
        $verifications = AttendanceVerification::where('created_at', '<', $limit)->delete();
        $challenges = LivenessChallenge::where('created_at', '<', $limit)->delete();
        $templates = 0;
        foreach (Employee::withTrashed()->where('is_active', false)->where('deactivated_at', '<', now()->subDays((int) setting('security.retention_template_days')))->whereHas('faceTemplates')->get() as $e) {
            $templates += $vault->purge($e);
            $e->update(['face_status' => 'none']);
        }
        if ($location || $verifications || $challenges || $templates) {
            AuditLogger::log('privacy.retention_applied', null, [], compact('location', 'verifications', 'challenges', 'templates'));
        }
        $this->line("Koordinat: $location, verifikasi: $verifications, tantangan: $challenges, template: $templates");

        return self::SUCCESS;
    }
}
