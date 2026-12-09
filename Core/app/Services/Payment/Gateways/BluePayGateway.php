<?php

namespace App\Services\Payment\Gateways;

use App\Contracts\Payment\PaymentGatewayInterface;
use App\DTO\Payment\GatewayCreateResult;
use App\DTO\Payment\GatewayVerifyResult;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * BluePay (blupal.net) gateway driver.
 *
 * @see blupay-api-docs.html — invoices are created in Rial; status is polled via
 *      GET and pushed via webhook. We always re-verify with GET before crediting.
 */
class BluePayGateway implements PaymentGatewayInterface
{
    public function identifier(): PaymentGateway
    {
        return PaymentGateway::Blupay;
    }

    public function createInvoice(Payment $payment): GatewayCreateResult
    {
        $config = $this->config();

        $response = Http::withHeaders(['X-API-Key' => $config['api_key']])
            ->acceptJson()
            ->timeout(30)
            ->post($this->endpoint($config, '/v1/invoices/create'), [
                'amount' => $payment->amount_irr,
            ])
            ->throw()
            ->json();

        if (! is_array($response) || ($response['success'] ?? false) !== true) {
            Log::warning('payment.blupay.create_failed', ['payment_id' => $payment->id, 'response' => $response]);

            throw new RuntimeException('BluePay invoice creation failed.');
        }

        return new GatewayCreateResult(
            invoiceId: (string) $response['invoice_id'],
            paymentLink: (string) $response['payment_link'],
            finalAmount: isset($response['final_amount']) ? (int) $response['final_amount'] : null,
            raw: $response,
        );
    }

    /**
     * Poll invoice status. BluePay may return `amount` (invoice base) and/or
     * `final_amount` (payable total incl. gateway fees). Amount matching is
     * handled in PaymentService using both fields plus the create-time snapshot.
     */
    public function verify(Payment $payment): GatewayVerifyResult
    {
        $config = $this->config();

        $response = Http::withHeaders(['X-API-Key' => $config['api_key']])
            ->acceptJson()
            ->timeout(30)
            ->get($this->endpoint($config, '/v1/invoices/'.$payment->gateway_invoice_id))
            ->throw()
            ->json();

        $remoteStatus = is_array($response) ? (string) ($response['status'] ?? '') : '';
        $status = $this->mapStatus($remoteStatus);
        
        return new GatewayVerifyResult(
            paid: $status === PaymentStatus::Paid,
            status: $status,
            amount: is_array($response) && isset($response['amount']) ? (int) $response['amount'] : null,
            raw: is_array($response) ? $response : [],
        );
    }

    private function mapStatus(string $remote): PaymentStatus
    {
        return match (strtoupper($remote)) {
            'PAID' => PaymentStatus::Paid,
            'EXPIRED' => PaymentStatus::Expired,
            'CANCELED', 'CANCELLED' => PaymentStatus::Canceled,
            'PENDING' => PaymentStatus::Pending,
            default => PaymentStatus::Pending,
        };
    }

    /** @return array{base_url: string, api_key: string} */
    private function config(): array
    {
        $config = config('nahsenas.payment.gateways.blupay');

        if (empty($config['api_key'])) {
            throw new RuntimeException('BluePay API key is not configured.');
        }

        return $config;
    }

    /** @param array{base_url: string} $config */
    private function endpoint(array $config, string $path): string
    {
        return rtrim($config['base_url'], '/').$path;
    }
}
