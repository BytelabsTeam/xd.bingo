<?php

namespace App\Contracts\Payment;

use App\DTO\Payment\GatewayCreateResult;
use App\DTO\Payment\GatewayVerifyResult;
use App\Enums\PaymentGateway;
use App\Models\Payment;

/**
 * Abstraction over a payment gateway. New methods (Zibal, crypto, …) implement
 * this contract and register in the PaymentGatewayManager registry — no other
 * code needs to change.
 */
interface PaymentGatewayInterface
{
    public function identifier(): PaymentGateway;

    /**
     * Create a remote invoice for the given (already persisted) payment and
     * return the redirect link the user must be sent to.
     */
    public function createInvoice(Payment $payment): GatewayCreateResult;

    /**
     * Re-query the gateway for the authoritative status of a payment. Used to
     * confirm a webhook before crediting coins.
     */
    public function verify(Payment $payment): GatewayVerifyResult;
}
