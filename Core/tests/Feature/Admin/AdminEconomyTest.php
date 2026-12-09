<?php

namespace Tests\Feature\Admin;

use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Enums\PlanDuration;
use App\Enums\SubscriptionSource;
use App\Enums\SubscriptionStatus;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Tests\Concerns\PlanTestHelpers;

class AdminEconomyTest extends AdminTestCase
{
    use PlanTestHelpers;

    public function test_retired_coin_economy_routes_are_gone(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/economy/coin-rates')->assertNotFound();
        $this->getJson('/api/admin/economy/coin-plans')->assertNotFound();
        $this->getJson('/api/admin/economy/feature-prices')->assertNotFound();
    }

    public function test_revenue_report_is_available(): void
    {
        $this->seed(ProductSettingsSeeder::class);
        $this->actingAsAdmin();

        $this->getJson('/api/admin/economy/revenue-report')
            ->assertOk()
            ->assertJsonStructure([
                'from',
                'to',
                'granularity',
                'timezone',
                'kpis' => [
                    'revenue_irr',
                    'orders',
                    'paying_users',
                    'delta',
                ],
                'series' => ['revenue', 'by_plan', 'by_duration'],
                'by_plan',
                'sku_matrix',
                'timing',
                'subscription_health',
                'payments' => ['count', 'total_irr'],
                'by_duration',
            ]);
    }

    public function test_revenue_report_counts_only_paid_cash_and_excludes_grants(): void
    {
        $buyer = User::factory()->create(['is_admin' => false]);
        $other = User::factory()->create(['is_admin' => false]);
        $proMonth = $this->planPrice('pro', PlanDuration::OneMonth);
        $plusYear = $this->planPrice('plus', PlanDuration::OneYear);

        Payment::query()->create([
            'user_id' => $buyer->id,
            'plan_price_id' => $proMonth->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'base_amount_irr' => 390000,
            'discount_amount_irr' => 0,
            'amount_irr' => 390000,
            'paid_at' => now()->subDays(2),
            'meta' => ['plan_code' => 'pro', 'duration' => '1_month'],
        ]);

        Payment::query()->create([
            'user_id' => $buyer->id,
            'plan_price_id' => $plusYear->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'base_amount_irr' => 5990000,
            'discount_amount_irr' => 100000,
            'amount_irr' => 5890000,
            'paid_at' => now()->subDay(),
            'meta' => ['plan_code' => 'plus', 'duration' => '1_year'],
        ]);

        // Must never enter cash KPIs.
        Payment::query()->create([
            'user_id' => $other->id,
            'plan_price_id' => $proMonth->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Pending,
            'base_amount_irr' => 390000,
            'discount_amount_irr' => 0,
            'amount_irr' => 390000,
            'paid_at' => null,
            'meta' => ['plan_code' => 'pro', 'duration' => '1_month'],
        ]);

        MemberSubscription::query()->create([
            'user_id' => $other->id,
            'plan_id' => $this->planByCode('pro')->id,
            'status' => SubscriptionStatus::Active,
            'source' => SubscriptionSource::Admin,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addDays(20),
            'duration' => PlanDuration::OneMonth,
        ]);

        MemberSubscription::query()->create([
            'user_id' => $buyer->id,
            'plan_id' => $this->planByCode('plus')->id,
            'plan_price_id' => $plusYear->id,
            'status' => SubscriptionStatus::Active,
            'source' => SubscriptionSource::Purchase,
            'starts_at' => now()->subDay(),
            'ends_at' => now()->addYear(),
            'duration' => PlanDuration::OneYear,
            'payment_id' => Payment::query()->where('amount_irr', 5890000)->value('id'),
        ]);

        $this->actingAsAdmin();

        $response = $this->getJson('/api/admin/economy/revenue-report?granularity=day')
            ->assertOk();

        $response
            ->assertJsonPath('payments.count', 2)
            ->assertJsonPath('payments.total_irr', 6280000)
            ->assertJsonPath('kpis.orders', 2)
            ->assertJsonPath('kpis.revenue_irr', 6280000)
            ->assertJsonPath('kpis.paying_users', 1)
            ->assertJsonPath('kpis.discount_irr', 100000)
            ->assertJsonPath('kpis.first_time_payers', 1)
            ->assertJsonPath('kpis.returning_payers', 0)
            ->assertJsonPath('kpis.first_time_orders', 1)
            ->assertJsonPath('kpis.returning_orders', 1)
            ->assertJsonPath('subscription_health.active_paid', 1)
            ->assertJsonPath('subscription_health.active_grant', 1)
            ->assertJsonPath('subscription_health.estimated_mrr_irr', (int) round(5890000 / 12));

        $byPlan = collect($response->json('by_plan'));
        $this->assertSame(390000, (int) $byPlan->firstWhere('plan_code', 'pro')['revenue_irr']);
        $this->assertSame(5890000, (int) $byPlan->firstWhere('plan_code', 'plus')['revenue_irr']);

        $sku = collect($response->json('sku_matrix'));
        $this->assertTrue($sku->contains(
            fn (array $row) => $row['plan_code'] === 'plus'
                && $row['duration'] === '1_year'
                && (int) $row['revenue_irr'] === 5890000
        ));
    }

    public function test_revenue_report_plan_filter_and_rejects_invalid_granularity(): void
    {
        $buyer = User::factory()->create(['is_admin' => false]);
        $pro = $this->planPrice('pro', PlanDuration::OneMonth);
        $ultra = $this->planPrice('ultra', PlanDuration::OneMonth);

        Payment::query()->create([
            'user_id' => $buyer->id,
            'plan_price_id' => $pro->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'base_amount_irr' => 390000,
            'discount_amount_irr' => 0,
            'amount_irr' => 390000,
            'paid_at' => now()->subDay(),
            'meta' => ['plan_code' => 'pro', 'duration' => '1_month'],
        ]);

        Payment::query()->create([
            'user_id' => $buyer->id,
            'plan_price_id' => $ultra->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'base_amount_irr' => 990000,
            'discount_amount_irr' => 0,
            'amount_irr' => 990000,
            'paid_at' => now()->subDay(),
            'meta' => ['plan_code' => 'ultra', 'duration' => '1_month'],
        ]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/economy/revenue-report?plan_code=pro')
            ->assertOk()
            ->assertJsonPath('kpis.revenue_irr', 390000)
            ->assertJsonPath('kpis.orders', 1);

        $this->getJson('/api/admin/economy/revenue-report?granularity=hour')
            ->assertStatus(422);
    }

    public function test_coin_grant_routes_are_gone(): void
    {
        $member = User::factory()->create();
        $this->actingAsAdmin();

        $this->postJson("/api/admin/economy/members/{$member->id}/grant", ['amount' => 20])
            ->assertNotFound();
    }
}
