<?php

namespace App\Exceptions;

use RuntimeException;

class EmailProviderException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly ?int $httpStatus = null,
        public readonly ?int $retryAfter = null,
        ?\Throwable $previous = null,
        public readonly bool $permanent = false,
    ) {
        parent::__construct($message, 0, $previous);
    }
}
