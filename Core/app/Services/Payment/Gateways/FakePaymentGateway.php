<?php

namespace App\Services\Payment\Gateways;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\DTO\Payment\GatewayCreateResult;
use App\DTO\Payment\GatewayVerifyResult;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Str;

/**
 * Local-only payment simulator. BluePay has no sandbox, so in `local` the
 * default gateway is this driver: it "creates" an invoice that points at our
 * own mock checkout page (MockPaymentController), and `verify()` reports the
 * outcome the tester chose on that page. Never used in production (the default
 * gateway there is Blupay).
 */
class FakePaymentGateway implements PaymentGatewayInterface
{
    public function identifier(): PaymentGateway
    {
        return PaymentGateway::Mock;
    }

    public function createInvoice(Payment $payment): GatewayCreateResult
    {
        $invoiceId = 'mock-'.$payment->id.'-'.Str::lower(Str::random(6));

        return new GatewayCreateResult(
            invoiceId: $invoiceId,
            paymentLink: url("/api/payments/mock/{$payment->id}"),
            finalAmount: (int) $payment->amount_irr,
            raw: ['mock' => true],
        );
    }

    public function verify(Payment $payment): GatewayVerifyResult
    {
        // The mock has no remote API to poll, so the simulated invoice state is
        // taken from the inbound mock webhook the checkout page posted (the
        // local stand-in for the gateway). This mirrors BluePayGateway::verify(),
        // which maps a polled remote status into a GatewayVerifyResult. Defaults
        // to PAID so a direct verify (no webhook context) still succeeds.
        $status = $this->mapStatus((string) request('status', 'PAID'));

        return new GatewayVerifyResult(
            paid: $status === PaymentStatus::Paid,
            status: $status,
            amount: (int) $payment->amount_irr,
            raw: ['mock' => true, 'amount' => (int) $payment->amount_irr],
        );
    }

    private function mapStatus(string $status): PaymentStatus
    {
        return match (strtoupper($status)) {
            'CANCELED', 'CANCELLED' => PaymentStatus::Canceled,
            'EXPIRED' => PaymentStatus::Expired,
            'FAILED' => PaymentStatus::Failed,
            default => PaymentStatus::Paid,
        };
    }
}
