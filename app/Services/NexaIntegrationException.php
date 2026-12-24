<?php

namespace App\Services;

use RuntimeException;

/**
 * Kegagalan komunikasi FBI ke NEXA. Status HTTP penerima dibawa supaya
 * job pengirim bisa membedakan error yang layak diulang (jaringan, 429,
 * 5xx) dari error validasi 4xx yang tidak akan sembuh dengan retry.
 * Pesan tidak pernah memuat token/API key.
 */
class NexaIntegrationException extends RuntimeException
{
    public function __construct(string $message, public readonly ?int $httpStatus = null)
    {
        parent::__construct($message);
    }

    public function retryable(): bool
    {
        return $this->httpStatus === null
            || $this->httpStatus === 429
            || $this->httpStatus >= 500;
    }
}
