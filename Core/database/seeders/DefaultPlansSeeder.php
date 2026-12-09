<?php

namespace Database\Seeders;

use App\Enums\PlanAccess;
use App\Enums\PlanDiscountType;
use App\Enums\PlanDuration;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanPrice;
use Illuminate\Database\Seeder;

class DefaultPlansSeeder extends Seeder
{
    /**
     * Canonical entitlement matrix (contract 9.0.0).
     *
     * @return array<string, array{0: PlanAccess, 1: ?int, 2: PlanQuotaPeriod}>
     */
    public static function entitlementsFor(string $code): array
    {
        $denied = [PlanAccess::Denied, null, PlanQuotaPeriod::None];
        $unlimited = [PlanAccess::Unlimited, null, PlanQuotaPeriod::None];

        return match ($code) {
            'free' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 50, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => $denied,
                PlanFeatureKey::LikeSend->value => [PlanAccess::Quota, 7, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::LikeUnlock->value => $denied,
                PlanFeatureKey::ProfileViewUnlock->value => $denied,
                PlanFeatureKey::DirectMessage->value => $denied,
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Quota, 2, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ChatAiSuggest->value => $denied,
                PlanFeatureKey::TruthOrDare->value => $denied,
                PlanFeatureKey::QuizBattle->value => $denied,
            ],
            'pro' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 100, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => $denied,
                PlanFeatureKey::LikeSend->value => [PlanAccess::Quota, 30, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::LikeUnlock->value => $unlimited,
                PlanFeatureKey::ProfileViewUnlock->value => $unlimited,
                PlanFeatureKey::DirectMessage->value => $denied,
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Quota, 10, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ChatAiSuggest->value => $denied,
                PlanFeatureKey::TruthOrDare->value => $denied,
                PlanFeatureKey::QuizBattle->value => $denied,
            ],
            'plus' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 150, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => $denied,
                PlanFeatureKey::LikeSend->value => $unlimited,
                PlanFeatureKey::LikeUnlock->value => $unlimited,
                PlanFeatureKey::ProfileViewUnlock->value => $unlimited,
                PlanFeatureKey::DirectMessage->value => [PlanAccess::Quota, 2, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Quota, 15, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ChatAiSuggest->value => $denied,
                PlanFeatureKey::TruthOrDare->value => $denied,
                PlanFeatureKey::QuizBattle->value => $denied,
            ],
            'ultra' => [
                PlanFeatureKey::DiscoveryProfiles->value => [PlanAccess::Quota, 200, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::DiscoveryBoostDays->value => [PlanAccess::Quota, 3, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::LikeSend->value => $unlimited,
                PlanFeatureKey::LikeUnlock->value => $unlimited,
                PlanFeatureKey::ProfileViewUnlock->value => $unlimited,
                PlanFeatureKey::DirectMessage->value => [PlanAccess::Quota, 5, PlanQuotaPeriod::DiscoveryPeriod],
                PlanFeatureKey::TagPairMatch->value => [PlanAccess::Quota, 20, PlanQuotaPeriod::Subscription],
                PlanFeatureKey::ChatAiSuggest->value => $denied,
                PlanFeatureKey::TruthOrDare->value => $denied,
                PlanFeatureKey::QuizBattle->value => $denied,
            ],
            default => throw new \InvalidArgumentException("Unknown plan code [{$code}]."),
        };
    }

    public function run(): void
    {
        if (Plan::query()->exists()) {
            return;
        }

        $this->plan('free', 'Free', 'Default access when no paid subscription is active.', true, 0, [], self::entitlementsFor('free'));

        $this->plan('pro', 'Pro', 'Pro subscription.', false, 1, [
            [PlanDuration::OneMonth, 390000, 0],
            [PlanDuration::SixMonths, 1990000, 10],
            [PlanDuration::OneYear, 3490000, 15],
        ], self::entitlementsFor('pro'));

        $this->plan('plus', 'Plus', 'Plus subscription.', false, 2, [
            [PlanDuration::OneMonth, 690000, 0],
            [PlanDuration::SixMonths, 3490000, 10],
            [PlanDuration::OneYear, 5990000, 15],
        ], self::entitlementsFor('plus'));

        $this->plan('ultra', 'Ultra', 'Ultra subscription.', false, 3, [
            [PlanDuration::OneMonth, 990000, 0],
            [PlanDuration::SixMonths, 4990000, 10],
            [PlanDuration::OneYear, 8990000, 15],
        ], self::entitlementsFor('ultra'));
    }

    /**
     * @param  list<array{0: PlanDuration, 1: int, 2: int}>  $prices
     * @param  array<string, array{0: PlanAccess, 1: ?int, 2: PlanQuotaPeriod}>  $entitlements
     */
    private function plan(
        string $code,
        string $name,
        string $description,
        bool $free,
        int $sort,
        array $prices,
        array $entitlements,
    ): void {
        $plan = Plan::query()->create([
            'code' => $code,
            'name' => $name,
            'description' => $description,
            'is_free_tier' => $free,
            'is_active' => true,
            'sort_order' => $sort,
        ]);

        $order = 0;
        foreach ($prices as [$duration, $price, $discountPercent]) {
            PlanPrice::query()->create([
                'plan_id' => $plan->id,
                'duration' => $duration,
                'price_irr' => $price,
                'discount_type' => $discountPercent > 0 ? PlanDiscountType::Percentage : PlanDiscountType::None,
                'discount_value' => $discountPercent,
                'is_active' => true,
                'sort_order' => $order++,
            ]);
        }

        foreach ($entitlements as $key => [$access, $limit, $period]) {
            PlanEntitlement::query()->create([
                'plan_id' => $plan->id,
                'feature_key' => $key,
                'access' => $access,
                'quota_limit' => $limit,
                'quota_period' => $period,
            ]);
        }
    }
}
