<?php

namespace App\Exceptions;

use App\Support\ApiErrorCode;
use RuntimeException;

class BusinessRuleException extends RuntimeException
{
    public readonly ?string $errorCode;

    /** @param  array<string, scalar|null>  $params */
    public function __construct(
        string $message,
        ApiErrorCode|string|null $errorCode = null,
        public readonly array $params = [],
    ) {
        $this->errorCode = $errorCode instanceof ApiErrorCode ? $errorCode->value : $errorCode;

        parent::__construct($message);
    }
}
