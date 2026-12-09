<?php

namespace Tests\Unit\Payment;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payment\Gateways\BluePayGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BluePayGatewayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'nahsenas.payment.gateways.blupay.base_url' => 'https://blupal.test/api',
            'nahsenas.payment.gateways.blupay.api_key' => 'test-blupay-key',
            'nahsenas.payment.gateways.blupay.webhook_token' => 'test-blupay-webhook-token',
        ]);
    }

    private function makePayment(): Payment
    {
        $payment = new Payment([
            'gateway' => PaymentGateway::Blupay,
            'status' => PaymentStatus::Pending,
            'coins' => 100,
            'amount_irr' => 1000000,
        ]);
        $payment->id = 1;
        $payment->gateway_invoice_id = '555';

        return $payment;
    }

    public function test_create_invoice_returns_link_and_invoice_id(): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/create' => Http::response([
                'success' => true,
                'invoice_id' => 123,
                'amount' => 1000000,
                'final_amount' => 1000123,
                'status' => 'PENDING',
                'payment_link' => 'https://blupal.test/payment/123',
            ]),
        ]);

        $result = (new BluePayGateway)->createInvoice($this->makePayment());

        $this->assertSame('123', $result->invoiceId);
        $this->assertSame('https://blupal.test/payment/123', $result->paymentLink);
        $this->assertSame(1000123, $result->finalAmount);

        Http::assertSent(fn ($request) => $request->hasHeader('X-API-Key', 'test-blupay-key')
            && $request['amount'] === 1000000);
    }

    public function test_create_invoice_throws_on_failure(): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/create' => Http::response([
                'success' => false,
                'error' => 'amount_too_low',
            ]),
        ]);

        $this->expectException(\RuntimeException::class);

        (new BluePayGateway)->createInvoice($this->makePayment());
    }

    public function test_verify_maps_paid_status(): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/555' => Http::response([
                'success' => true,
                'invoice_id' => 555,
                'status' => 'PAID',
                'amount' => 1000000,
            ]),
        ]);

        $result = (new BluePayGateway)->verify($this->makePayment());

        $this->assertTrue($result->paid);
        $this->assertSame(PaymentStatus::Paid, $result->status);
        $this->assertSame(1000000, $result->amount);
    }

    public function test_verify_prefers_amount_over_final_amount(): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/555' => Http::response([
                'success' => true,
                'invoice_id' => 555,
                'status' => 'PAID',
                'amount' => 1000000,
                'final_amount' => 1000123,
            ]),
        ]);

        $result = (new BluePayGateway)->verify($this->makePayment());

        $this->assertSame(1000000, $result->amount);
        $this->assertSame(1000123, $result->raw['final_amount']);
    }

    public function test_verify_reads_final_amount_when_amount_absent(): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/555' => Http::response([
                'success' => true,
                'invoice_id' => 555,
                'status' => 'PAID',
                'final_amount' => 1000123,
            ]),
        ]);

        $result = (new BluePayGateway)->verify($this->makePayment());

        $this->assertNull($result->amount);
        $this->assertSame(1000123, $result->raw['final_amount']);
    }

    public function test_verify_maps_non_paid_statuses(): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/555' => Http::response([
                'success' => true,
                'status' => 'EXPIRED',
            ]),
        ]);

        $result = (new BluePayGateway)->verify($this->makePayment());

        $this->assertFalse($result->paid);
        $this->assertSame(PaymentStatus::Expired, $result->status);
    }
}
