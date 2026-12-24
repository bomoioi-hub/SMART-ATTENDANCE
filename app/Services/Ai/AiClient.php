<?php

namespace App\Services\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/** Klien AI service. Setiap permintaan ditandatangani HMAC dan setiap jawaban diverifikasi tanda tangannya. */
class AiClient
{
    /** @throws AiException */
    public function request(string $method, string $path, ?array $payload = null, ?int $timeout = null): array
    {
        $secret = (string) config('attendance.ai.secret');
        if (strlen($secret) < 32) {
            throw new AiException('not_configured', 'AI service belum dikonfigurasi. Isi AI_SERVICE_SECRET (minimal 32 karakter).');
        }
        $body = $payload === null ? '' : json_encode($payload, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $ts = (string) time();
        $nonce = Str::random(32);
        $signature = hash_hmac('sha256', implode("\n", [$method, $path, $ts, $nonce, hash('sha256', $body)]), $secret);

        try {
            $http = Http::timeout($timeout ?? config('attendance.ai.timeout'))->connectTimeout(3)->acceptJson()
                ->withHeaders(['X-Timestamp' => $ts, 'X-Nonce' => $nonce, 'X-Signature' => $signature]);
            if ($body !== '') {
                $http->withBody($body, 'application/json');
            }
            $res = $http->send($method, config('attendance.ai.url').$path);
        } catch (ConnectionException) {
            throw new AiException('unavailable', 'AI service tidak dapat dihubungi. Verifikasi wajah tidak tersedia saat ini.');
        }

        if ($res->status() === 401) {
            throw new AiException('unauthorized', 'AI service menolak tanda tangan. Samakan AI_SERVICE_SECRET dan jam kedua layanan.');
        }
        $expected = hash_hmac('sha256', implode("\n", [$nonce, (string) $res->status(), hash('sha256', $res->body())]), $secret);
        if (! hash_equals($expected, (string) $res->header('X-Response-Signature'))) {
            throw new AiException('bad_signature', 'Jawaban AI service tidak lolos pemeriksaan keaslian.');
        }
        if ($res->failed()) {
            throw new AiException((string) ($res->json('code') ?? 'error'), (string) ($res->json('message') ?? 'AI service gagal memproses permintaan.'), $res->status());
        }

        return $res->json();
    }

    /** @return array{ok:bool,message:string,data:array,latency:?int} */
    public function status(): array
    {
        $t = microtime(true);
        try {
            $data = $this->request('GET', '/v1/status', null, 4);

            return ['ok' => true, 'message' => 'Aktif', 'data' => $data, 'latency' => (int) ((microtime(true) - $t) * 1000)];
        } catch (AiException $e) {
            return ['ok' => false, 'message' => $e->getMessage(), 'data' => [], 'latency' => null];
        }
    }
}
