<?php

namespace App\Services\Attendance;

use App\Models\AttendanceEvent;
use App\Models\AttendanceVerification;
use App\Models\Employee;
use App\Models\FaceEnrollment;
use App\Models\LivenessChallenge;
use App\Models\LivenessResult;
use App\Models\RegisteredDevice;
use App\Models\User;
use App\Notifications\SystemNotice;
use App\Services\Ai\AiClient;
use App\Services\Ai\AiException;
use App\Services\Ai\BiometricVault;
use App\Services\AuditLogger;
use App\Services\Geo\GeofenceService;
use App\Services\License\LicenseService;
use App\Services\Notify\Notifier;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Alur verifikasi video langsung: tantangan dari server, frame berurutan, keputusan akhir.
 *
 * Browser tidak pernah mengirim hasil verifikasi. Browser hanya mengirim frame; AI service menilai, Laravel memeriksa
 * tanda tangan jawabannya dan menerapkan ambangnya sendiri.
 */
class VerificationFlow
{
    public const MESSAGES = [
        'face_not_detected' => 'Wajah tidak terdeteksi. Posisikan wajah di dalam bingkai dan lepaskan penutup wajah.',
        'multiple_faces' => 'Terdeteksi lebih dari satu wajah. Pastikan hanya Anda yang terlihat kamera.',
        'poor_lighting' => 'Pencahayaan kurang memadai. Hadapkan wajah ke sumber cahaya, bukan membelakanginya.',
        'low_quality' => 'Kualitas video terlalu rendah. Bersihkan lensa, dekatkan wajah, dan pegang perangkat lebih stabil.',
        'liveness_failed' => 'Pemeriksaan liveness gagal. Gunakan wajah langsung di depan kamera, bukan foto atau layar.',
        'challenge_incomplete' => 'Gerakan yang diminta belum lengkap. Ikuti petunjuk satu per satu.',
        'face_mismatch' => 'Wajah tidak cocok dengan data yang terdaftar untuk akun ini.',
        'verification_timeout' => 'Waktu verifikasi habis. Mulai lagi ketika Anda siap.',
        'threshold' => 'Skor verifikasi belum memenuhi ambang yang ditetapkan institusi.',
        'too_many_attempts' => 'Batas percobaan verifikasi tercapai. Tunggu 15 menit atau ajukan verifikasi manual.',
    ];

    public function __construct(
        private readonly AiClient $ai,
        private readonly BiometricVault $vault,
        private readonly AttendanceEngine $engine,
        private readonly GeofenceService $geofence,
        private readonly RiskEngine $risk,
        private readonly LicenseService $license,
        private readonly Notifier $notifier,
    ) {}

    /** Langkah 1: periksa kelayakan lalu terbitkan tantangan acak. */
    public function start(User $user, Employee $employee, string $purpose, Request $request): array
    {
        if (! $this->license->isWritable()) {
            throw new AttendanceException('license', $this->license->warning() ?? 'Aplikasi berada dalam mode baca-saja.', 423);
        }
        foreach (['biometric', 'location'] as $need) {
            if (! $user->hasConsent($need)) {
                throw new AttendanceException('consent', 'Persetujuan pemrosesan data biometrik dan lokasi belum diberikan.', 403);
            }
        }
        if ($purpose === 'enrollment') {
            $this->assertMayEnroll($employee);
        } else {
            if (! $employee->activeTemplate()->exists()) {
                throw new AttendanceException('not_enrolled', 'Wajah Anda belum terdaftar. Lakukan registrasi wajah lebih dulu.');
            }
            $this->engine->assertNotDuplicate($employee, $purpose, $this->engine->resolve($employee, $purpose, now()));
        }
        $attempts = LivenessChallenge::where('employee_id', $employee->id)->where('created_at', '>=', now()->subMinutes(15))
            ->whereIn('status', ['failed', 'expired', 'streaming', 'issued'])->count();
        if ($attempts >= setting('ai.max_attempts')) {
            throw new AttendanceException('too_many_attempts', self::MESSAGES['too_many_attempts'], 429);
        }
        $device = $this->device($employee, $request);

        $sequence = $this->randomSequence($purpose);
        $nonce = Str::random(48);
        $ttl = (int) setting('ai.verification_timeout') + ($purpose === 'enrollment' ? 30 : 0);
        $challenge = LivenessChallenge::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $user->id, 'employee_id' => $employee->id, 'purpose' => $purpose,
            'nonce_hash' => hash('sha256', $nonce), 'session_hash' => $this->sessionHash($request), 'sequence' => $sequence,
            'attempt' => $attempts + 1, 'device_id' => $device?->id, 'ip_address' => $request->ip(), 'expires_at' => now()->addSeconds($ttl),
        ]);
        try {
            $this->ai->request('POST', '/v1/sessions', [
                'session_id' => $challenge->uuid, 'nonce' => $nonce, 'purpose' => $purpose, 'sequence' => $sequence, 'ttl' => $ttl,
                'min_quality' => (float) setting('ai.min_face_quality'),
            ]);
        } catch (AiException $e) {
            $challenge->delete(); // gangguan layanan tidak menghabiskan jatah percobaan pegawai
            throw $e;
        }

        return [
            'id' => $challenge->uuid, 'nonce' => $nonce, 'sequence' => $sequence, 'expires_in' => $ttl,
            'attempts_left' => max(0, (int) setting('ai.max_attempts') - $attempts - 1),
        ];
    }

    /** Langkah 2: teruskan rangkaian frame. Nomor kiriman harus naik; pemutaran ulang ditolak. */
    public function frames(User $user, string $uuid, string $nonce, int $batch, array $frames, Request $request): array
    {
        $challenge = $this->owned($user, $uuid, $nonce, $request);
        $claimed = LivenessChallenge::whereKey($challenge->id)->whereIn('status', ['issued', 'streaming'])->where('last_batch', '<', $batch)
            ->update(['last_batch' => $batch, 'status' => 'streaming']);
        if (! $claimed) {
            $this->risk->flag($challenge->employee, 'replay', 'medium', 'Kiriman frame dengan nomor urut lama diterima ulang.', ['batch' => $batch]);
            throw new AttendanceException('replay', 'Kiriman ini sudah pernah diproses.', 409);
        }

        return $this->ai->request('POST', "/v1/sessions/{$challenge->uuid}/frames", ['nonce' => $nonce, 'batch' => $batch, 'frames' => $frames]);
    }

    /** Langkah 3 untuk absensi. */
    public function completeAttendance(User $user, string $uuid, string $nonce, array $gps, Request $request): AttendanceEvent
    {
        $challenge = $this->claim($user, $uuid, $nonce, $request, false);
        $employee = $challenge->employee;
        $type = $challenge->purpose;
        $now = now();
        $t = microtime(true);
        $face = $this->finalize($challenge, $nonce, $this->vault->vectors($employee));
        $latency = (int) ((microtime(true) - $t) * 1000);

        $verification = new AttendanceVerification([
            'employee_id' => $employee->id, 'liveness_challenge_id' => $challenge->id, 'type' => $type, 'latency_ms' => $latency,
            'face_similarity' => $face['similarity'] ?? null, 'face_threshold' => setting('ai.face_threshold'),
            'liveness_score' => $face['liveness_score'] ?? null, 'liveness_threshold' => setting('ai.liveness_threshold'),
            'model_version' => $face['model_version'] ?? null,
        ]);
        if ($reason = $this->rejection($face, true)) {
            $verification->fill(['result' => 'rejected', 'reason_code' => $reason])->save();
            $challenge->update(['status' => 'failed']);
            $this->risk->afterFailedVerification($employee, $reason, ['similarity' => $face['similarity'] ?? null, 'liveness' => $face['liveness_score'] ?? null, 'verification' => $verification->id]);
            throw new AttendanceException($reason, self::MESSAGES[$reason] ?? 'Verifikasi gagal.');
        }

        $day = $this->engine->resolve($employee, $type, $now);
        [$mode, $travel] = $this->engine->locationMode($employee, $day->date, $type);
        $geo = $this->geofence->evaluate($employee, $gps['latitude'], $gps['longitude'], $gps['accuracy'], $now, $mode, $travel);
        $verification->fill(['result' => $geo['decision'], 'reason_code' => $geo['decision'] === 'accepted' ? null : $geo['result'], 'geofence_result' => $geo['result']])->save();

        $data = [
            'latitude' => $gps['latitude'], 'longitude' => $gps['longitude'], 'accuracy' => $gps['accuracy'],
            'client_timestamp' => $gps['timestamp'] ? Carbon::createFromTimestampMs($gps['timestamp'], config('app.timezone')) : null,
            'geofence_polygon_id' => $geo['polygon']?->id, 'geofence_result' => $geo['result'], 'distance_m' => $geo['distance'],
            'attendance_verification_id' => $verification->id, 'device_id' => $challenge->device_id,
            'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 490, ''),
        ];
        if ($geo['decision'] === 'rejected') {
            // Ditolak tetap dicatat sebagai jejak, tetapi tidak dihubungkan ke rekaman harian.
            $event = AttendanceEvent::create([...$data, 'receipt_no' => AttendanceEngine::receipt($now), 'employee_id' => $employee->id, 'type' => $type, 'occurred_at' => $now, 'status' => 'rejected', 'reason' => $geo['message']]);
            $this->risk->afterEvent($event);
            $this->notifier->send($user, new SystemNotice('Absensi ditolak', $geo['message'], route('attendance.live', ['type' => $type]), 'attendance'));
            $e = new RejectedAttendance($geo['result'], $geo['message']);
            $e->event = $event;
            throw $e;
        }

        $event = $this->engine->record($employee, $type, $now, [...$data, 'status' => $geo['decision'], 'reason' => $geo['message']], $day);
        $challenge->update(['status' => 'consumed']);
        $this->risk->afterEvent($event);
        $label = $event->typeLabel();
        $this->notifier->send($user, new SystemNotice(
            $geo['decision'] === 'accepted' ? "$label berhasil" : "$label menunggu verifikasi",
            $geo['decision'] === 'accepted' ? "Tercatat pukul {$now->format('H.i')} dengan nomor bukti {$event->receipt_no}." : $geo['message'],
            route('attendance.receipt', $event), 'attendance'));

        return $event;
    }

    /** Langkah 3 untuk registrasi wajah. */
    public function completeEnrollment(User $user, string $uuid, string $nonce, Request $request): FaceEnrollment
    {
        $challenge = $this->claim($user, $uuid, $nonce, $request, true);
        $employee = $challenge->employee;
        $this->assertMayEnroll($employee);
        $face = $this->finalize($challenge, $nonce, []);
        $base = ['employee_id' => $employee->id, 'liveness_challenge_id' => $challenge->id, 'frames_used' => $face['frames_used'] ?? 0, 'quality_score' => $face['quality_score'] ?? null];
        if ($reason = $this->rejection($face, false)) {
            FaceEnrollment::create([...$base, 'status' => 'failed', 'reason_code' => $reason]);
            $challenge->update(['status' => 'failed']);
            throw new AttendanceException($reason, self::MESSAGES[$reason] ?? 'Registrasi gagal.');
        }
        $enrollment = FaceEnrollment::create([...$base, 'status' => 'completed', 'authorized_by' => $employee->face_status === 'reset_authorized' ? $employee->updated_by : null]);
        $this->vault->store($employee, $face['embedding'], $face['model_version'], (float) $face['quality_score'], $enrollment);
        $challenge->update(['status' => 'consumed']);
        AuditLogger::log('face.enrolled', $employee, [], ['quality' => $face['quality_score'], 'model' => $face['model_version']]);

        return $enrollment;
    }

    /** Keputusan mandiri Laravel atas skor mentah; kesimpulan AI service tidak diterima begitu saja. */
    private function rejection(array $face, bool $needsMatch): ?string
    {
        if (! ($face['passed'] ?? false) || ($face['result'] ?? '') !== 'passed') {
            return $face['result'] ?? 'liveness_failed';
        }
        if (($face['liveness_score'] ?? 0) < setting('ai.liveness_threshold') || ($face['active_score'] ?? 0) < 1) {
            return 'liveness_failed';
        }
        if ($needsMatch && ($face['similarity'] ?? 0) < setting('ai.face_threshold')) {
            return 'face_mismatch';
        }
        if (! $needsMatch && count($face['embedding'] ?? []) < 128) {
            return 'low_quality';
        }

        return null;
    }

    private function finalize(LivenessChallenge $challenge, string $nonce, array $templates): array
    {
        try {
            $face = $this->ai->request('POST', "/v1/sessions/{$challenge->uuid}/finalize", [
                'nonce' => $nonce, 'templates' => $templates,
                'face_threshold' => (float) setting('ai.face_threshold'), 'liveness_threshold' => (float) setting('ai.liveness_threshold'),
            ]);
        } catch (AiException $e) {
            $challenge->update(['status' => $e->isOutage() ? 'expired' : 'failed']);
            throw $e;
        }
        if (($face['session_id'] ?? '') !== $challenge->uuid) {
            throw new AiException('bad_signature', 'Jawaban AI service bukan untuk sesi ini.');
        }
        LivenessResult::create([
            'liveness_challenge_id' => $challenge->id, 'result' => $face['result'], 'passive_score' => $face['passive_score'] ?? null,
            'temporal_score' => $face['temporal_score'] ?? null, 'active_score' => $face['active_score'] ?? null, 'quality_score' => $face['quality_score'] ?? null,
            'frames_analyzed' => $face['frames'] ?? 0, 'details' => $face['details'] ?? null,
        ]);

        return $face;
    }

    private function owned(User $user, string $uuid, string $nonce, Request $request): LivenessChallenge
    {
        $c = LivenessChallenge::with('employee')->where('uuid', $uuid)->where('user_id', $user->id)->first();
        if (! $c || ! hash_equals($c->nonce_hash, hash('sha256', $nonce)) || ! hash_equals($c->session_hash, $this->sessionHash($request))) {
            throw new AttendanceException('invalid_session', 'Sesi verifikasi tidak dikenal.', 404);
        }
        if ($c->expires_at->isPast()) {
            LivenessChallenge::whereKey($c->id)->whereIn('status', ['issued', 'streaming'])->update(['status' => 'expired']);
            throw new AttendanceException('verification_timeout', self::MESSAGES['verification_timeout'], 410);
        }

        return $c;
    }

    /** Menandai tantangan terpakai secara atomik sehingga tidak dapat diselesaikan dua kali. */
    private function claim(User $user, string $uuid, string $nonce, Request $request, bool $enrollment): LivenessChallenge
    {
        $c = $this->owned($user, $uuid, $nonce, $request);
        if (($c->purpose === 'enrollment') !== $enrollment) {
            throw new AttendanceException('invalid_session', 'Sesi verifikasi tidak sesuai tujuannya.', 404);
        }
        if (! $this->license->isWritable()) {
            throw new AttendanceException('license', 'Aplikasi berada dalam mode baca-saja.', 423);
        }
        if (! LivenessChallenge::whereKey($c->id)->where('status', 'streaming')->whereNull('consumed_at')->update(['consumed_at' => now()])) {
            throw new AttendanceException('replay', 'Sesi verifikasi ini sudah dipakai.', 409);
        }

        return $c->refresh();
    }

    public function assertMayEnroll(Employee $employee): void
    {
        if ($employee->face_status === 'enrolled' && $employee->activeTemplate()->exists()) {
            throw new AttendanceException('already_enrolled', 'Wajah sudah terdaftar. Registrasi ulang memerlukan otorisasi admin kepegawaian.', 403);
        }
    }

    /** Selalu memuat minimal satu gerakan menoleh supaya kedalaman wajah dapat dinilai. */
    private function randomSequence(string $purpose): array
    {
        $turn = ['turn_left', 'turn_right'][random_int(0, 1)];
        $rest = array_values(array_diff(['blink', 'turn_left', 'turn_right'], [$turn]));
        $n = $purpose === 'enrollment' ? 3 : (int) setting('ai.challenge_steps');
        $steps = [$turn];
        while (count($steps) < $n && $rest) {
            $steps[] = array_splice($rest, random_int(0, count($rest) - 1), 1)[0];
        }
        for ($i = count($steps) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$steps[$i], $steps[$j]] = [$steps[$j], $steps[$i]];
        }

        return [...$steps, 'center'];
    }

    public function device(Employee $employee, Request $request): ?RegisteredDevice
    {
        $policy = setting('attendance.device_binding');
        $id = (string) $request->cookie('sa_device');
        if ($policy === 'off' || strlen($id) < 32) {
            if ($policy === 'enforce') {
                throw new AttendanceException('device', 'Perangkat tidak dikenali. Izinkan cookie lalu muat ulang halaman.', 403);
            }

            return null;
        }
        $hash = hash_hmac('sha256', $id, (string) config('app.key'));
        $device = RegisteredDevice::firstOrNew(['employee_id' => $employee->id, 'device_hash' => $hash]);
        $isNew = ! $device->exists;
        if ($isNew) {
            $first = ! $employee->devices()->exists();
            $device->fill(['status' => $policy === 'enforce' && ! $first ? 'pending' : 'active', 'first_seen_at' => now(), 'label' => self::deviceLabel((string) $request->userAgent())]);
        }
        $device->fill(['last_seen_at' => now(), 'user_agent' => Str::limit((string) $request->userAgent(), 490, '')])->save();
        $this->risk->deviceSeen($employee, $device, $isNew);
        if ($device->status === 'blocked' || ($policy === 'enforce' && $device->status === 'pending')) {
            throw new AttendanceException('device', $device->status === 'blocked' ? 'Perangkat ini diblokir. Hubungi admin kepegawaian.' : 'Perangkat baru terdeteksi dan menunggu persetujuan admin kepegawaian.', 403);
        }

        return $device;
    }

    public static function deviceLabel(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android', (bool) preg_match('/iPhone|iPad/', $ua) => 'iOS',
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => 'Perangkat',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => 'Browser',
        };

        return "$browser di $os";
    }

    private function sessionHash(Request $request): string
    {
        $token = $request->user()?->currentAccessToken();
        $id = $token && isset($token->id) ? 'token:'.$token->id : 'session:'.($request->hasSession() ? $request->session()->getId() : '');

        return hash('sha256', $id);
    }
}
