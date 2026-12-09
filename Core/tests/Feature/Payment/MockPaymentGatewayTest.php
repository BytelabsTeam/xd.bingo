<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class MockPaymentGatewayTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['nahsenas.payment.default' => 'Mock']);
        config(['nahsenas.payment.gateways.mock.webhook_token' => 'test-mock-webhook-token']);
    }

    public function test_initiate_uses_mock_gateway_and_links_to_mock_page(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $this->planPrice()->id,
        ])
            ->assertCreated()
            ->assertJsonPath('status', PaymentStatus::Pending->value);

        $paymentId = $response->json('payment_id');
        $this->assertStringContainsString("/api/payments/mock/{$paymentId}", (string) $response->json('redirect_url'));
        $this->assertDatabaseHas('payments', [
            'id' => $paymentId,
            'gateway' => PaymentGateway::Mock->value,
        ]);
    }

    public function test_mock_webhook_activates_subscription(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $paymentId = $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $this->planPrice()->id,
        ])->json('payment_id');

        $invoiceId = (string) Payment::query()->findOrFail($paymentId)->gateway_invoice_id;
        $token = config('nahsenas.payment.gateways.mock.webhook_token');

        $this->postJson("/api/payments/webhook/mock/{$token}", [
            'invoice_id' => $invoiceId,
            'status' => 'PAID',
        ])->assertOk();

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
    }
}
