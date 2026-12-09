<?php

namespace Tests\Feature\Integration;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class IntegrationOpsTest extends TestCase
{
    use IntegrationTestHelpers;
    use PlanTestHelpers;
    use RefreshDatabase;

    public function test_revenue_report_requires_integration_secret(): void
    {
        $this->getJson('/api/integration/economy/revenue-report')
            ->assertUnauthorized();
    }

    public function test_telegram_secret_can_fetch_revenue_and_overview(): void
    {
        $this->withHeaders([
            'Authorization' => 'Bearer '.self::TELEGRAM_SECRET,
            'Accept' => 'application/json',
        ])->getJson('/api/integration/economy/revenue-report')
            ->assertOk();

        $this->withHeaders([
            'Authorization' => 'Bearer '.self::TELEGRAM_SECRET,
            'Accept' => 'application/json',
        ])->getJson('/api/integration/analytics/overview')
            ->assertOk();
    }

    public function test_telegram_secret_can_mark_payment_paid(): void
    {
        $member = User::factory()->create(['is_admin' => false]);
        $price = $this->planPrice();

        $payment = Payment::query()->create([
            'user_id' => $member->id,
            'plan_price_id' => $price->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Failed,
            'base_amount_irr' => 390000,
            'discount_amount_irr' => 0,
            'amount_irr' => 390000,
        ]);

        $this->withHeaders([
            'Authorization' => 'Bearer '.self::TELEGRAM_SECRET,
            'Accept' => 'application/json',
        ])->getJson("/api/integration/members/{$member->id}/payments?status[]=Failed")
            ->assertOk()
            ->assertJsonPath('data.0.id', $payment->id);

        $this->withHeaders([
            'Authorization' => 'Bearer '.self::TELEGRAM_SECRET,
            'Accept' => 'application/json',
        ])->postJson("/api/integration/payments/{$payment->id}/mark-paid")
            ->assertOk()
            ->assertJsonPath('data.status', 'Paid');

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $member->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
    }
}
