<?php

namespace App\Exceptions;

use RuntimeException;

class PlanGateException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $params
     */
    public function __construct(
        public readonly string $errorCode,
        public readonly int $status,
        public readonly array $params = [],
        string $message = 'Plan gate blocked this action.',
    ) {
        parent::__construct($message);
    }

    public function feature(): ?string
    {
        $feature = $this->params['feature'] ?? null;

        return is_string($feature) && $feature !== '' ? $feature : null;
    }
}
