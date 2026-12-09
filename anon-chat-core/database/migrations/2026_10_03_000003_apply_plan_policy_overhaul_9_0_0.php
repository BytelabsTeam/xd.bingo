<?php

use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\ProductSettingKey;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\ProductSetting;
use Database\Seeders\DefaultPlansSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;

return new class extends Migration
{
    public function up(): void
    {
        $settings = [
            ProductSettingKey::DiscoveryRefreshIntervalMinutes->value => 1440,
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value => 1440,
            ProductSettingKey::DiscoveryMaxListSize->value => 200,
        ];

        foreach ($settings as $key => $value) {
            ProductSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => ['v' => $value], 'updated_at' => now()],
            );
        }

        Cache::forget('product_settings:all');

        foreach (['free', 'pro', 'plus', 'ultra'] as $code) {
            $plan = Plan::query()->where('code', $code)->first();
            if ($plan === null) {
                continue;
            }

            foreach (DefaultPlansSeeder::entitlementsFor($code) as $featureKey => [$access, $limit, $period]) {
                PlanEntitlement::query()->updateOrCreate(
                    [
                        'plan_id' => $plan->id,
                        'feature_key' => $featureKey,
                    ],
                    [
                        'access' => $access,
                        'quota_limit' => $limit,
                        'quota_period' => $period,
                        'limits_by_gender' => null,
                    ],
                );
            }
        }
    }

    public function down(): void
    {
        $settings = [
            ProductSettingKey::DiscoveryRefreshIntervalMinutes->value => 30,
            ProductSettingKey::DiscoveryExhaustedCooldownMinutes->value => 120,
            ProductSettingKey::DiscoveryMaxListSize->value => 50,
        ];

        foreach ($settings as $key => $value) {
            ProductSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => ['v' => $value], 'updated_at' => now()],
            );
        }

        Cache::forget('product_settings:all');

        $legacy = [
            'free' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 50, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => [PlanAccess::Quota, 0, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::LikeSend->value => [PlanAccess::Quota, 10, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::LikeUnlock->value => [PlanAccess::Quota, 2, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ProfileViewUnlock->value => [PlanAccess::Quota, 2, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::DirectMessage->value => [PlanAccess::Quota, 3, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::ChatAiSuggest->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::TruthOrDare->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::QuizBattle->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
            ],
            'pro' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 80, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => [PlanAccess::Quota, 3, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::LikeSend->value => [PlanAccess::Quota, 30, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::LikeUnlock->value => [PlanAccess::Quota, 10, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ProfileViewUnlock->value => [PlanAccess::Quota, 10, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::DirectMessage->value => [PlanAccess::Quota, 15, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Unlimited, null, PlanQuotaPeriod::None],
                PlanFeatureKey::ChatAiSuggest->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::TruthOrDare->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::QuizBattle->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
            ],
            'plus' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 150, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => [PlanAccess::Quota, 5, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::LikeSend->value => [PlanAccess::Quota, 50, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::LikeUnlock->value => [PlanAccess::Quota, 30, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ProfileViewUnlock->value => [PlanAccess::Quota, 30, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::DirectMessage->value => [PlanAccess::Quota, 25, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Unlimited, null, PlanQuotaPeriod::None],
                PlanFeatureKey::ChatAiSuggest->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::TruthOrDare->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::QuizBattle->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
            ],
            'ultra' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 400, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => [PlanAccess::Quota, 8, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::LikeSend->value => [PlanAccess::Unlimited, null, PlanQuotaPeriod::None],
                PlanFeatureKey::LikeUnlock->value => [PlanAccess::Unlimited, null, PlanQuotaPeriod::None],
                PlanFeatureKey::ProfileViewUnlock->value => [PlanAccess::Unlimited, null, PlanQuotaPeriod::None],
                PlanFeatureKey::DirectMessage->value => [PlanAccess::Quota, 40, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Unlimited, null, PlanQuotaPeriod::None],
                PlanFeatureKey::ChatAiSuggest->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::TruthOrDare->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
                PlanFeatureKey::QuizBattle->value => [PlanAccess::Binary, null, PlanQuotaPeriod::None],
            ],
        ];

        foreach ($legacy as $code => $entitlements) {
            $plan = Plan::query()->where('code', $code)->first();
            if ($plan === null) {
                continue;
            }

            foreach ($entitlements as $featureKey => [$access, $limit, $period]) {
                PlanEntitlement::query()->updateOrCreate(
                    [
                        'plan_id' => $plan->id,
                        'feature_key' => $featureKey,
                    ],
                    [
                        'access' => $access,
                        'quota_limit' => $limit,
                        'quota_period' => $period,
                        'limits_by_gender' => null,
                    ],
                );
            }
        }
    }
};
