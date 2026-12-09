<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class PaymentCancelTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);

        config([
            'nahsenas.payment.default' => 'Blupay',
            'nahsenas.payment.min_amount_irr' => 100000,
            'nahsenas.payment.gateways.blupay.base_url' => 'https://blupal.test/api',
            'nahsenas.payment.gateways.blupay.api_key' => 'test-blupay-key',
            'nahsenas.payment.gateways.blupay.webhook_token' => 'test-blupay-webhook-token',
        ]);
    }

    private function fakeGatewayCreate(int $amount = 390000): void
    {
        Http::fake([
            'blupal.test/api/v1/invoices/create' => Http::response([
                'success' => true,
                'invoice_id' => 9001,
                'amount' => $amount,
                'final_amount' => $amount,
                'status' => 'PENDING',
                'payment_link' => 'https://blupal.test/payment/9001',
            ]),
        ]);
    }

    private function fakeVerify(string $status, ?int $amount = 390000): void
    {
        $body = ['success' => true, 'invoice_id' => 9001, 'status' => $status];
        if ($amount !== null) {
            $body['amount'] = $amount;
        }

        Http::fake([
            'blupal.test/api/v1/invoices/9001' => Http::response($body),
        ]);
    }

    private function initiate(User $user): int
    {
        $this->fakeGatewayCreate();
        Sanctum::actingAs($user);

        return (int) $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $this->planPrice()->id,
        ])->json('payment_id');
    }

    public function test_cancel_marks_pending_payment_canceled_when_gateway_still_pending(): void
    {
        $user = User::factory()->create();
        $paymentId = $this->initiate($user);
        $this->fakeVerify('PENDING');

        $this->postJson("/api/plans/purchase/{$paymentId}/cancel")
            ->assertOk()
            ->assertJsonPath('status', PaymentStatus::Canceled->value);
    }

    public function test_cancel_activates_when_gateway_now_reports_paid(): void
    {
        $user = User::factory()->create();
        $paymentId = $this->initiate($user);
        $this->fakeVerify('PAID');

        $this->postJson("/api/plans/purchase/{$paymentId}/cancel")
            ->assertOk()
            ->assertJsonPath('status', PaymentStatus::Paid->value);

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
    }
}
