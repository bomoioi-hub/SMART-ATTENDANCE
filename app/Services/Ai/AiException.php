<?php

namespace App\Services\Ai;

use RuntimeException;

class AiException extends RuntimeException
{
    public function __construct(public readonly string $reason, string $message, public readonly int $status = 503)
    {
        parent::__construct($message);
    }

    /** Layanan benar-benar tidak tersedia (bukan penolakan yang sah atas permintaan). */
    public function isOutage(): bool
    {
        return in_array($this->reason, ['not_configured', 'unavailable', 'unauthorized', 'bad_signature', 'busy'], true) || $this->status >= 500;
    }
}
