<?php

namespace App\Exceptions;

use RuntimeException;

class CoreApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?array $body = null,
    ) {
        parent::__construct($message);
    }
}
