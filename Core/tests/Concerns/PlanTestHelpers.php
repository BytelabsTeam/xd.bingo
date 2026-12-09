<?php

namespace Tests\Concerns;

use App\Enums\PlanAccess;
use App\Enums\PlanDuration;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\SubscriptionSource;
use App\Models\MemberSubscription;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanPrice;
use App\Models\User;
use App\Services\Plan\SubscriptionActivationService;

trait PlanTestHelpers
{
    protected function planByCode(string $code): Plan
    {
        return Plan::query()->where('code', $code)->firstOrFail();
    }

    protected function planPrice(string $code = 'pro', PlanDuration $duration = PlanDuration::OneMonth): PlanPrice
    {
        return PlanPrice::query()
            ->where('plan_id', $this->planByCode($code)->id)
            ->where('duration', $duration)
            ->firstOrFail();
    }

    protected function grantPlan(User $user, string $code = 'pro', int $days = 30): void
    {
        app(SubscriptionActivationService::class)->grant(
            $user,
            $this->planByCode($code),
            now()->addDays($days),
            SubscriptionSource::Admin,
        );
    }

    /**
     * Override a feature entitlement on every seeded plan (for gameplay/feature tests
     * that are not asserting the production matrix).
     */
    protected function allowPlanFeature(
        PlanFeatureKey $feature,
        PlanAccess $access = PlanAccess::Binary,
        ?int $quotaLimit = null,
        PlanQuotaPeriod $period = PlanQuotaPeriod::None,
    ): void {
        PlanEntitlement::query()
            ->where('feature_key', $feature)
            ->update([
                'access' => $access,
                'quota_limit' => $quotaLimit,
                'quota_period' => $period,
                'limits_by_gender' => null,
            ]);
    }

    protected function allowRetiredGamePlanFeatures(): void
    {
        $this->allowPlanFeature(PlanFeatureKey::TruthOrDare);
        $this->allowPlanFeature(PlanFeatureKey::QuizBattle);
        $this->allowPlanFeature(PlanFeatureKey::ChatAiSuggest);
    }

    protected function rewardPlanDays(User $user, ?string $reason = null): int
    {
        return (int) MemberSubscription::query()
            ->where('user_id', $user->id)
            ->where('source', SubscriptionSource::Reward)
            ->get()
            ->sum(function (MemberSubscription $sub) use ($reason): int {
                if ($reason !== null && ($sub->meta['reward_reason'] ?? null) !== $reason) {
                    return 0;
                }

                return (int) ($sub->meta['days'] ?? 0);
            });
    }
}
