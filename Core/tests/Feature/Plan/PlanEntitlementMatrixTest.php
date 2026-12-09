<?php

namespace Tests\Feature\Plan;

use App\Enums\Gender;
use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\ProductSettingKey;
use App\Models\PlanEntitlement;
use App\Models\User;
use App\Services\Plan\PlanGateService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Database\Seeders\DefaultPlansSeeder;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\PlanTestHelpers;
use Tests\TestCase;

class PlanEntitlementMatrixTest extends TestCase
{
    use PlanTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_seeded_matrix_matches_contract_9_0_0(): void
    {
        foreach (['free', 'pro', 'plus', 'ultra'] as $code) {
            $plan = $this->planByCode($code);
            $expected = DefaultPlansSeeder::entitlementsFor($code);

            foreach ($expected as $featureKey => [$access, $limit, $period]) {
                $row = PlanEntitlement::query()
                    ->where('plan_id', $plan->id)
                    ->where('feature_key', $featureKey)
                    ->first();

                $this->assertNotNull($row, "Missing entitlement {$featureKey} on {$code}");
                $this->assertSame($access, $row->access, "{$code}.{$featureKey} access");
                $this->assertSame($limit, $row->quota_limit, "{$code}.{$featureKey} limit");
                $this->assertSame($period, $row->quota_period, "{$code}.{$featureKey} period");
            }
        }
    }

    public function test_discovery_clock_defaults_are_24_hours_and_max_list_allows_ultra(): void
    {
        $settings = app(ProductSettingsService::class);

        $this->assertSame(1440, $settings->getInt(ProductSettingKey::DiscoveryRefreshIntervalMinutes, 0));
        $this->assertSame(1440, $settings->getInt(ProductSettingKey::DiscoveryExhaustedCooldownMinutes, 0));
        $this->assertSame(200, $settings->getInt(ProductSettingKey::DiscoveryMaxListSize, 0));
    }

    public function test_free_remaining_quotas_snapshot(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/plans/me')
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free')
            ->assertJsonPath('remaining_quotas.discovery_profiles', 50)
            ->assertJsonPath('remaining_quotas.like_send', 7)
            ->assertJsonPath('remaining_quotas.like_unlock', 0)
            ->assertJsonPath('remaining_quotas.profile_view_unlock', 0)
            ->assertJsonPath('remaining_quotas.direct_message', 0)
            ->assertJsonPath('remaining_quotas.tag_pair_match', 2)
            ->assertJsonPath('remaining_quotas.discovery_boost_days', 0)
            ->assertJsonPath('remaining_quotas.chat_ai_suggest', 0)
            ->assertJsonPath('remaining_quotas.truth_or_dare', 0)
            ->assertJsonPath('remaining_quotas.quiz_battle', 0);
    }

    public function test_paid_plan_remaining_quotas_snapshot(): void
    {
        $gate = app(PlanGateService::class);

        $pro = User::factory()->create();
        $this->grantPlan($pro, 'pro');
        $this->assertSame(100, $gate->remaining($pro, PlanFeatureKey::DiscoveryProfiles));
        $this->assertSame(30, $gate->remaining($pro, PlanFeatureKey::LikeSend));
        $this->assertNull($gate->remaining($pro, PlanFeatureKey::LikeUnlock));
        $this->assertNull($gate->remaining($pro, PlanFeatureKey::ProfileViewUnlock));
        $this->assertSame(0, $gate->remaining($pro, PlanFeatureKey::DirectMessage));
        $this->assertSame(10, $gate->remaining($pro, PlanFeatureKey::TagPairMatch));
        $this->assertSame(0, $gate->remaining($pro, PlanFeatureKey::DiscoveryBoostDays));

        $plus = User::factory()->create();
        $this->grantPlan($plus, 'plus');
        $this->assertSame(150, $gate->remaining($plus, PlanFeatureKey::DiscoveryProfiles));
        $this->assertNull($gate->remaining($plus, PlanFeatureKey::LikeSend));
        $this->assertSame(2, $gate->remaining($plus, PlanFeatureKey::DirectMessage));
        $this->assertSame(15, $gate->remaining($plus, PlanFeatureKey::TagPairMatch));
        $this->assertSame(0, $gate->remaining($plus, PlanFeatureKey::DiscoveryBoostDays));

        $ultra = User::factory()->create();
        $this->grantPlan($ultra, 'ultra');
        $this->assertSame(200, $gate->remaining($ultra, PlanFeatureKey::DiscoveryProfiles));
        $this->assertNull($gate->remaining($ultra, PlanFeatureKey::LikeSend));
        $this->assertSame(5, $gate->remaining($ultra, PlanFeatureKey::DirectMessage));
        $this->assertSame(20, $gate->remaining($ultra, PlanFeatureKey::TagPairMatch));
        $this->assertSame(3, $gate->remaining($ultra, PlanFeatureKey::DiscoveryBoostDays));
    }

    public function test_catalog_entitlements_expose_new_matrix(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $response = $this->getJson('/api/plans')->assertOk();
        $byCode = collect($response->json())->keyBy('code');

        $this->assertSame(PlanAccess::Quota->value, $byCode['pro']['entitlements']['discovery_profiles']['access']);
        $this->assertSame(100, $byCode['pro']['entitlements']['discovery_profiles']['quota_limit']);
        $this->assertSame(PlanQuotaPeriod::DiscoveryPeriod->value, $byCode['pro']['entitlements']['discovery_profiles']['quota_period']);

        $this->assertSame(PlanAccess::Denied->value, $byCode['pro']['entitlements']['direct_message']['access']);
        $this->assertSame(PlanAccess::Unlimited->value, $byCode['plus']['entitlements']['like_send']['access']);
        $this->assertSame(2, $byCode['plus']['entitlements']['direct_message']['quota_limit']);
        $this->assertSame(PlanQuotaPeriod::DiscoveryPeriod->value, $byCode['plus']['entitlements']['direct_message']['quota_period']);

        $this->assertSame(3, $byCode['ultra']['entitlements']['discovery_boost_days']['quota_limit']);
        $this->assertSame(PlanAccess::Denied->value, $byCode['plus']['entitlements']['discovery_boost_days']['access']);
        $this->assertSame(20, $byCode['ultra']['entitlements']['tag_pair_match']['quota_limit']);
        $this->assertSame(PlanQuotaPeriod::Subscription->value, $byCode['ultra']['entitlements']['tag_pair_match']['quota_period']);
        $this->assertSame(PlanAccess::Denied->value, $byCode['ultra']['entitlements']['quiz_battle']['access']);
    }

    public function test_free_like_unlock_is_denied(): void
    {
        $viewer = User::factory()->create(['gender' => Gender::Female]);
        $liker = User::factory()->create(['gender' => Gender::Male]);

        \App\Models\MemberLike::query()->create([
            'liker_id' => $liker->id,
            'liked_id' => $viewer->id,
        ]);

        Sanctum::actingAs($viewer);
        $likeId = (int) \App\Models\MemberLike::query()
            ->where('liker_id', $liker->id)
            ->where('liked_id', $viewer->id)
            ->value('id');

        $this->postJson('/api/likes/unlock', ['like_id' => $likeId])
            ->assertStatus(403)
            ->assertJsonPath('code', ApiErrorCode::PlanAccessDenied->value);
    }

    public function test_retired_game_features_are_denied_on_all_tiers(): void
    {
        foreach (['free', 'pro', 'plus', 'ultra'] as $code) {
            $user = User::factory()->create();
            if ($code !== 'free') {
                $this->grantPlan($user, $code);
            }

            foreach ([
                PlanFeatureKey::ChatAiSuggest,
                PlanFeatureKey::TruthOrDare,
                PlanFeatureKey::QuizBattle,
            ] as $feature) {
                $this->assertSame(
                    0,
                    app(PlanGateService::class)->remaining($user, $feature),
                    "{$code}.{$feature->value} should be denied",
                );
            }
        }
    }
}
