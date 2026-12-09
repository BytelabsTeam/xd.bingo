<?php

namespace App\Exceptions;

use RuntimeException;

class TelegramRateLimitException extends RuntimeException
{
    public function __construct(
        public readonly int $retryAfter,
        string $message = 'Telegram rate limit exceeded.',
    ) {
        parent::__construct($message);
    }
}
