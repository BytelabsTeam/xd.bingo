<?php

namespace Tests\Feature\Payment;

use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class PaymentPurchaseTest extends TestCase
{
    use IntegrationTestHelpers;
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

    public function test_catalog_includes_computed_pricing(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/plans')
            ->assertOk()
            ->assertJsonFragment(['code' => 'pro']);
    }

    public function test_initiate_snapshots_pricing_on_payment(): void
    {
        $this->fakeGatewayCreate();
        $price = $this->planPrice();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $price->id,
            'return_url' => 'https://platform.test/plans',
        ])
            ->assertCreated()
            ->assertJsonPath('redirect_url', 'https://blupal.test/payment/9001')
            ->assertJsonPath('status', PaymentStatus::Pending->value);

        $this->assertDatabaseHas('payments', [
            'user_id' => $user->id,
            'plan_price_id' => $price->id,
            'status' => PaymentStatus::Pending->value,
            'gateway_invoice_id' => '9001',
        ]);
    }

    public function test_initiate_rejects_inactive_price(): void
    {
        $price = $this->planPrice();
        $price->update(['is_active' => false]);
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/plans/purchase/initiate', ['plan_price_id' => $price->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'plan.inactive');
    }

    public function test_purchase_status_scoped_to_owner(): void
    {
        $this->fakeGatewayCreate();
        $owner = User::factory()->create();
        Sanctum::actingAs($owner);

        $paymentId = $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $this->planPrice()->id,
        ])->json('payment_id');

        $this->getJson("/api/plans/purchase/{$paymentId}")->assertOk();

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/plans/purchase/{$paymentId}")->assertNotFound();
    }

    public function test_gateway_return_redirects_to_platform_return_url(): void
    {
        $this->fakeGatewayCreate();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $this->planPrice()->id,
            'return_url' => 'https://platform.test/plans',
        ])->assertCreated();

        $this->get('/plans?invoice_id=9001')
            ->assertRedirect('https://platform.test/plans');
    }

    public function test_webhook_activates_subscription_and_is_idempotent(): void
    {
        $this->fakeGatewayCreate();
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $paymentId = $this->postJson('/api/plans/purchase/initiate', [
            'plan_price_id' => $this->planPrice()->id,
        ])->json('payment_id');

        Http::fake([
            'blupal.test/api/v1/invoices/9001' => Http::response([
                'success' => true,
                'invoice_id' => 9001,
                'status' => 'PAID',
                'amount' => 390000,
            ]),
        ]);

        $token = config('nahsenas.payment.gateways.blupay.webhook_token');
        $payload = ['event' => 'payment.completed', 'invoice_id' => 9001, 'status' => 'PAID'];

        $this->postJson("/api/payments/webhook/blupay/{$token}", $payload)
            ->assertOk()
            ->assertJsonPath('received', true);

        $this->assertDatabaseHas('payments', ['id' => $paymentId, 'status' => PaymentStatus::Paid->value]);
        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $this->planByCode('pro')->id,
            'status' => SubscriptionStatus::Active->value,
        ]);

        $this->postJson("/api/payments/webhook/blupay/{$token}", $payload)->assertOk();
        $this->assertSame(1, \App\Models\MemberSubscription::query()->where('user_id', $user->id)->where('status', SubscriptionStatus::Active)->count());
    }

    public function test_retired_wallet_routes_are_gone(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/wallet/balance')->assertNotFound();
        $this->getJson('/api/wallet/coin-plans')->assertNotFound();
        $this->postJson('/api/wallet/purchase/initiate', ['coin_plan_id' => 1])->assertNotFound();
    }
}
