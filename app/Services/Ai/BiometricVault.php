<?php

namespace App\Services\Ai;

use App\Models\Employee;
use App\Models\FaceEnrollment;
use App\Models\FaceTemplate;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Penyimpanan template wajah terenkripsi dengan kunci tersendiri (BIOMETRIC_KEY), terpisah dari APP_KEY. */
class BiometricVault
{
    private function encrypter(): Encrypter
    {
        $key = base64_decode(str_replace('base64:', '', (string) config('attendance.biometric_key')), true);
        if (! $key || strlen($key) !== 32) {
            throw new RuntimeException('BIOMETRIC_KEY belum dikonfigurasi. Jalankan: php artisan attendance:prepare');
        }

        return new Encrypter($key, 'AES-256-GCM');
    }

    public function store(Employee $employee, array $embedding, string $model, float $quality, ?FaceEnrollment $enrollment = null): FaceTemplate
    {
        return DB::transaction(function () use ($employee, $embedding, $model, $quality, $enrollment) {
            $this->purge($employee);
            $template = FaceTemplate::create([
                'employee_id' => $employee->id, 'face_enrollment_id' => $enrollment?->id,
                'embedding' => $this->encrypter()->encryptString(json_encode(['e' => $employee->id, 'v' => $embedding])),
                'model' => $model, 'dimension' => count($embedding), 'quality_score' => $quality, 'enrolled_at' => now(),
            ]);
            $employee->update(['face_status' => 'enrolled']);

            return $template;
        });
    }

    /** @return list<list<float>> */
    public function vectors(Employee $employee): array
    {
        return $employee->faceTemplates()->where('is_active', true)->get()->map(function ($t) use ($employee) {
            $data = json_decode($this->encrypter()->decryptString($t->embedding), true);
            // Ciphertext terikat pada pegawai: baris yang dipindahkan ke pegawai lain ditolak.
            if (($data['e'] ?? null) !== $employee->id) {
                throw new RuntimeException('Template wajah tidak cocok dengan pemiliknya.');
            }

            return $data['v'];
        })->all();
    }

    /** Menghapus template secara permanen, bukan soft delete. */
    public function purge(Employee $employee): int
    {
        return FaceTemplate::where('employee_id', $employee->id)->delete();
    }
}
