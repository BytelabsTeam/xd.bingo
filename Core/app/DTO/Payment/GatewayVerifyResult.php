<?php

namespace App\DTO\Payment;

use App\Enums\PaymentStatus;

/**
 * Result of verifying an invoice status on a payment gateway.
 */
class GatewayVerifyResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly bool $paid,
        public readonly PaymentStatus $status,
        public readonly ?int $amount = null,
        public readonly array $raw = [],
    ) {}
}
