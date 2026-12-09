<?php

namespace App\Services\Plan;

use App\Enums\PlanFeatureKey;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\User;

class PlanEntitlementService
{
    public function __construct(
        private readonly ActiveSubscriptionResolver $subscriptions,
    ) {}

    public function forUser(User $user, PlanFeatureKey $feature): ?PlanEntitlement
    {
        return $this->forPlan($this->subscriptions->currentPlan($user), $feature);
    }

    public function forPlan(Plan $plan, PlanFeatureKey $feature): ?PlanEntitlement
    {
        $plan->loadMissing('entitlements');

        return $plan->entitlements->first(
            static fn (PlanEntitlement $row): bool => $row->feature_key === $feature,
        );
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function mapForPlan(Plan $plan): array
    {
        $plan->loadMissing('entitlements');
        $map = [];

        foreach ($plan->entitlements as $entitlement) {
            $map[$entitlement->feature_key->value] = [
                'access' => $entitlement->access->value,
                'quota_limit' => $entitlement->quota_limit,
                'quota_period' => $entitlement->quota_period->value,
                'limits_by_gender' => $entitlement->limits_by_gender,
            ];
        }

        return $map;
    }
}
