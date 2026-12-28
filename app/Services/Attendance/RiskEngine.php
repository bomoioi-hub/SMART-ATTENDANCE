<?php

namespace App\Services\Attendance;

use App\Models\AnomalyDetection;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceEvent;
use App\Models\AttendanceVerification;
use App\Models\Employee;
use App\Models\RegisteredDevice;
use App\Notifications\SystemNotice;
use App\Services\Geo\Geometry;
use App\Services\Notify\Notifier;
use Carbon\CarbonInterface;
use Illuminate\Support\Str;

/**
 * Aturan deteksi risiko. Hasilnya adalah bahan pemeriksaan bagi manusia: tidak satu pun aturan di sini
 * membatalkan absensi atau memberi sanksi secara otomatis.
 */
class RiskEngine
{
    public function flag(Employee $employee, string $type, string $risk, string $explanation, array $evidence = [], string $source = 'rule', ?CarbonInterface $at = null): ?AnomalyDetection
    {
        $at ??= now();
        // Satu jenis anomali per pegawai per hari cukup dicatat sekali agar antrean pemeriksaan tidak banjir.
        $exists = AnomalyDetection::where('employee_id', $employee->id)->where('type', $type)->whereDate('occurred_at', $at)->first();
        if ($exists) {
            if ($exists->status === 'open' && $this->rank($risk) > $this->rank($exists->risk_level)) {
                $exists->update(['risk_level' => $risk, 'explanation' => $explanation, 'evidence' => $evidence]);
            }

            return null;
        }
        $row = AnomalyDetection::create([
            'code' => 'AN-'.$at->format('ymd').'-'.strtoupper(Str::random(6)), 'employee_id' => $employee->id, 'occurred_at' => $at,
            'type' => $type, 'source' => $source, 'risk_level' => $risk, 'explanation' => $explanation, 'evidence' => $evidence,
        ]);
        if ($risk === 'high') {
            app(Notifier::class)->toPermission('anomalies.review', new SystemNotice('Anomali risiko tinggi', "{$employee->name}: {$row->typeLabel()}. Perlu pemeriksaan.", route('anomalies.show', $row), 'anomaly'));
        }

        return $row;
    }

    /** Dipanggil setelah verifikasi wajah gagal. */
    public function afterFailedVerification(Employee $employee, string $reason, array $evidence): void
    {
        if ($reason === 'face_mismatch') {
            $n = $this->failures($employee, 'face_mismatch', 60 * 24);
            $this->flag($employee, 'face_mismatch', $n >= 3 ? 'high' : 'medium', "Wajah di kamera tidak cocok dengan template pegawai ($n kali dalam 24 jam).", $evidence);
        } elseif ($reason === 'liveness_failed') {
            $n = $this->failures($employee, 'liveness_failed', 60 * 24);
            $this->flag($employee, 'liveness_failed', $n >= 3 ? 'high' : 'medium', "Pemeriksaan liveness gagal ($n kali dalam 24 jam). Penyebabnya bisa foto atau layar, bisa juga kamera atau cahaya yang buruk.", $evidence);
        }
        $total = $this->failures($employee, null, 60);
        if ($total >= 5) {
            $this->flag($employee, 'repeated_failure', 'medium', "Verifikasi gagal $total kali dalam satu jam.", ['failures' => $total]);
        }
    }

    public function afterEvent(AttendanceEvent $event): void
    {
        $e = $event->employee;
        if ($event->client_timestamp && ($skew = abs($event->client_timestamp->diffInSeconds($event->occurred_at))) > 300) {
            $this->flag($e, 'clock_skew', $skew > 3600 ? 'medium' : 'low', 'Jam perangkat berbeda '.round($skew / 60).' menit dari jam server.', ['skew_seconds' => (int) $skew]);
        }
        if ($event->latitude === null) {
            return;
        }
        if ($event->accuracy !== null && $event->accuracy < 1) {
            $this->flag($e, 'mock_location', 'medium', 'Akurasi GPS dilaporkan di bawah 1 meter, tidak lazim untuk ponsel. Mungkin aplikasi lokasi tiruan.', ['accuracy' => $event->accuracy]);
        } elseif ($event->accuracy > setting('attendance.gps_max_accuracy')) {
            $this->flag($e, 'gps_accuracy', 'low', 'Akurasi GPS '.round($event->accuracy).' m melampaui batas kebijakan.', ['accuracy' => $event->accuracy]);
        }
        $same = AttendanceEvent::where('employee_id', $e->id)->whereKeyNot($event->id)->where('occurred_at', '>=', now()->subDays(14))
            ->where('latitude', $event->latitude)->where('longitude', $event->longitude)->count();
        if ($same >= 5) {
            $this->flag($e, 'mock_location', 'medium', "Koordinat sama persis hingga digit terakhir pada $same absensi lain dalam 14 hari. GPS nyata selalu sedikit berubah.", ['identical' => $same]);
        }
        $prev = AttendanceEvent::where('employee_id', $e->id)->whereKeyNot($event->id)->whereNotNull('latitude')->where('occurred_at', '<', $event->occurred_at)->latest('occurred_at')->first();
        if ($prev) {
            $meters = max(0, Geometry::haversine($prev->latitude, $prev->longitude, $event->latitude, $event->longitude) - ($prev->accuracy + $event->accuracy));
            $hours = max($prev->occurred_at->diffInSeconds($event->occurred_at) / 3600, 1 / 60);
            $speed = $meters / 1000 / $hours;
            if ($meters > 5000 && $speed > 250) {
                $this->flag($e, 'impossible_travel', $speed > 900 ? 'high' : 'medium', 'Berpindah '.round($meters / 1000, 1).' km dalam '.minutes_text((int) round($hours * 60)).' (sekitar '.round($speed).' km/jam).', ['distance_m' => (int) $meters, 'speed_kmh' => (int) $speed, 'previous_event' => $prev->receipt_no]);
            } elseif ($meters > 3000 && $event->attendance_record_id === $prev->attendance_record_id && $event->geofence_result === 'inside' && ! $e->isMultiSite()) { // supervisor memang boleh berpindah lokasi
                $this->flag($e, 'location_inconsistent', 'low', 'Dua absensi pada hari kerja yang sama berjarak '.round($meters / 1000, 1).' km.', ['distance_m' => (int) $meters]);
            }
        }
    }

    public function deviceSeen(Employee $employee, RegisteredDevice $device, bool $isNew): void
    {
        $others = RegisteredDevice::where('device_hash', $device->device_hash)->where('employee_id', '!=', $employee->id)->where('last_seen_at', '>=', now()->subDays(30))->with('employee:id,name')->get();
        if ($others->isNotEmpty()) {
            $n = $others->count() + 1;
            $this->flag($employee, 'shared_device', $n >= 3 ? 'high' : 'medium', "Perangkat ini dipakai $n akun pegawai dalam 30 hari terakhir.", ['accounts' => $n, 'device' => $device->label]);
        }
        if ($isNew && $employee->devices()->count() > 1) {
            $this->flag($employee, 'new_device', 'low', 'Absensi dari perangkat yang belum pernah dipakai pegawai ini.', ['device' => $device->label]);
        }
    }

    public function afterCorrectionRequest(Employee $employee): void
    {
        $n = AttendanceCorrection::where('employee_id', $employee->id)->where('submitted_at', '>=', now()->subDays(30))->count();
        if ($n >= 4) {
            $this->flag($employee, 'repeated_correction', $n >= 8 ? 'medium' : 'low', "Mengajukan $n koreksi absensi dalam 30 hari.", ['corrections' => $n]);
        }
    }

    private function failures(Employee $employee, ?string $reason, int $minutes): int
    {
        return AttendanceVerification::where('employee_id', $employee->id)->where('result', 'rejected')->where('created_at', '>=', now()->subMinutes($minutes))
            ->when($reason, fn ($q) => $q->where('reason_code', $reason), fn ($q) => $q->whereIn('reason_code', ['face_mismatch', 'liveness_failed', 'challenge_incomplete']))->count();
    }

    private function rank(string $risk): int
    {
        return ['low' => 1, 'medium' => 2, 'high' => 3][$risk];
    }
}
