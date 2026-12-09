<?php

namespace App\DTO\Payment;

/**
 * Result of creating an invoice on a payment gateway.
 */
class GatewayCreateResult
{
    /**
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public readonly string $invoiceId,
        public readonly string $paymentLink,
        public readonly ?int $finalAmount = null,
        public readonly array $raw = [],
    ) {}
}
