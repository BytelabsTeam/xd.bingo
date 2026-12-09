<?php

namespace Tests\Feature\Plan;

use App\Enums\Gender;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\SubscriptionStatus;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Services\Plan\PlanGateService;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class PlanGateAndQuotaTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_catalog_lists_purchasable_plans_without_free_tier(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/plans')->assertOk();
        $codes = collect($response->json())->pluck('code')->all();

        $this->assertContains('pro', $codes);
        $this->assertContains('plus', $codes);
        $this->assertContains('ultra', $codes);
        $this->assertNotContains('free', $codes);
    }

    public function test_me_defaults_to_free_tier(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/plans/me')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free')
            ->assertJsonPath('remaining_quotas.like_send', 7);
    }

    public function test_like_send_quota_exceeded_returns_429(): void
    {
        $sender = User::factory()->create(['gender' => Gender::Male]);
        $target = User::factory()->create();
        PlanEntitlement::query()
            ->where('plan_id', $this->planByCode('free')->id)
            ->where('feature_key', PlanFeatureKey::LikeSend)
            ->update(['access' => PlanAccess::Quota, 'quota_limit' => 1]);

        Sanctum::actingAs($sender);
        $this->postJson('/api/likes', ['user_id' => $target->id])->assertCreated();

        $other = User::factory()->create();
        $this->postJson('/api/likes', ['user_id' => $other->id])
            ->assertStatus(429)
            ->assertJsonPath('code', ApiErrorCode::PlanQuotaExceeded->value);
    }

    public function test_boost_denied_on_free(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/discovery/boost')
            ->assertStatus(403)
            ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);
    }

    public function test_ultra_plan_unlocks_boost_quota(): void
    {
        $user = User::factory()->create();
        $this->grantPlan($user, 'ultra');
        Sanctum::actingAs($user);

        $remaining = app(PlanGateService::class)->remaining($user, PlanFeatureKey::DiscoveryBoostDays);
        $this->assertSame(3, $remaining);
    }

    public function test_pro_and_plus_deny_boost(): void
    {
        foreach (['pro', 'plus'] as $code) {
            $user = User::factory()->create();
            $this->grantPlan($user, $code);
            Sanctum::actingAs($user);

            $this->postJson('/api/discovery/boost')
                ->assertStatus(403)
                ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);
        }
    }

    public function test_downgrade_is_scheduled_until_current_ends(): void
    {
        $user = User::factory()->create();
        $this->grantPlan($user, 'ultra', 10);

        app(\App\Services\Plan\SubscriptionActivationService::class)->applyPaidPlan(
            $user,
            $this->planByCode('pro'),
            \App\Enums\PlanDuration::OneMonth,
            now()->addDays(30),
            \App\Enums\SubscriptionSource::Purchase,
        );

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $this->planByCode('ultra')->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $this->planByCode('pro')->id,
            'status' => SubscriptionStatus::Scheduled->value,
        ]);
    }

    public function test_gender_quota_override(): void
    {
        $male = User::factory()->create(['gender' => Gender::Male]);
        PlanEntitlement::query()
            ->where('plan_id', $this->planByCode('free')->id)
            ->where('feature_key', PlanFeatureKey::LikeSend)
            ->update([
                'access' => PlanAccess::Quota,
                'quota_limit' => 10,
                'limits_by_gender' => ['Male' => 1, 'Female' => 10, 'Other' => 10],
            ]);

        Sanctum::actingAs($male);
        $this->postJson('/api/likes', ['user_id' => User::factory()->create(['gender' => Gender::Female])->id])->assertCreated();
        $this->postJson('/api/likes', ['user_id' => User::factory()->create(['gender' => Gender::Female])->id])
            ->assertStatus(429)
            ->assertJsonPath('code', ApiErrorCode::PlanQuotaExceeded->value);
    }

    public function test_bootstrap_has_subscription_not_coin_costs(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/miniapp/bootstrap')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free')
            ->assertJsonMissingPath('coin_costs')
            ->assertJsonMissingPath('wallet');
    }

    public function test_upgrade_is_immediate(): void
    {
        $user = User::factory()->create();
        $this->grantPlan($user, 'pro', 30);
        $this->grantPlan($user, 'ultra', 30);

        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $this->planByCode('ultra')->id,
            'status' => SubscriptionStatus::Active->value,
        ]);
        $this->assertDatabaseHas('member_subscriptions', [
            'user_id' => $user->id,
            'plan_id' => $this->planByCode('pro')->id,
            'status' => SubscriptionStatus::Canceled->value,
        ]);
    }
}
