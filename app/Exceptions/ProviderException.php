<?php

namespace App\Exceptions;

use RuntimeException;

class ProviderException extends RuntimeException
{
    public function __construct(
        string $provider = 'unknown',
        string $reason = 'unknown error',
        ?\Throwable $previous = null,
    ) {
        parent::__construct(
            message: "Provider '{$provider}' failed: {$reason}",
            previous: $previous,
        );
    }
}
