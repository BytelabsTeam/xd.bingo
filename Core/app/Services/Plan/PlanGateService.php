<?php

namespace App\Services\Plan;

use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Exceptions\PlanAccessDeniedException;
use App\Exceptions\PlanQuotaExceededException;
use App\Models\PlanEntitlement;
use App\Models\User;

class PlanGateService
{
    public function __construct(
        private readonly PlanEntitlementService $entitlements,
        private readonly QuotaUsageService $quotas,
        private readonly ActiveSubscriptionResolver $subscriptions,
    ) {}

    public function entitlement(User $user, PlanFeatureKey $feature): PlanEntitlement
    {
        $entitlement = $this->entitlements->forUser($user, $feature);
        if ($entitlement === null) {
            throw new PlanAccessDeniedException($feature);
        }

        return $entitlement;
    }

    public function assertAccess(User $user, PlanFeatureKey $feature): PlanEntitlement
    {
        $entitlement = $this->entitlement($user, $feature);

        if ($entitlement->access === PlanAccess::Denied) {
            throw new PlanAccessDeniedException($feature);
        }

        if ($entitlement->access === PlanAccess::Quota) {
            $limit = $entitlement->limitFor($user->gender);
            if ($limit === null || $limit <= 0) {
                throw new PlanAccessDeniedException($feature);
            }
        }

        return $entitlement;
    }

    public function assertAndConsume(User $user, PlanFeatureKey $feature, int $amount = 1): void
    {
        $entitlement = $this->assertAccess($user, $feature);

        if (! $entitlement->access->isConsumable() || $amount <= 0) {
            return;
        }

        $limit = (int) $entitlement->limitFor($user->gender);
        $periodKey = $this->quotas->periodKey($user, $entitlement);
        $this->quotas->consume($user, $feature, $periodKey, $amount, $limit);
    }

    public function remaining(User $user, PlanFeatureKey $feature): ?int
    {
        $entitlement = $this->entitlements->forUser($user, $feature);
        if ($entitlement === null || $entitlement->access === PlanAccess::Denied) {
            return 0;
        }

        if ($entitlement->access === PlanAccess::Unlimited || $entitlement->access === PlanAccess::Binary) {
            return null;
        }

        $limit = (int) $entitlement->limitFor($user->gender);
        $used = $this->quotas->used($user, $feature, $this->quotas->periodKey($user, $entitlement));

        return max(0, $limit - $used);
    }

    public function quotaLimit(User $user, PlanFeatureKey $feature): ?int
    {
        $entitlement = $this->entitlements->forUser($user, $feature);
        if ($entitlement === null || $entitlement->access === PlanAccess::Denied) {
            return 0;
        }

        if ($entitlement->access === PlanAccess::Unlimited || $entitlement->access === PlanAccess::Binary) {
            return null;
        }

        return $entitlement->limitFor($user->gender);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function snapshot(User $user): array
    {
        $plan = $this->subscriptions->currentPlan($user);
        $subscription = $this->subscriptions->activeSubscription($user);
        $scheduled = $this->subscriptions->scheduledSubscription($user);
        $entitlements = $this->entitlements->mapForPlan($plan);
        $remaining = [];

        foreach (PlanFeatureKey::cases() as $feature) {
            $remaining[$feature->value] = $this->remaining($user, $feature);
        }

        return [
            'subscription' => [
                'plan' => [
                    'id' => $plan->id,
                    'code' => $plan->code,
                    'name' => $plan->name,
                    'is_free_tier' => $plan->is_free_tier,
                    'sort_order' => $plan->sort_order,
                ],
                'starts_at' => $subscription?->starts_at?->toIso8601String(),
                'ends_at' => $subscription?->ends_at?->toIso8601String(),
                'source' => $subscription?->source?->value,
                'status' => $subscription?->status?->value,
                'duration' => $subscription?->duration?->value,
            ],
            'scheduled' => $scheduled === null ? null : [
                'plan' => [
                    'id' => $scheduled->plan->id,
                    'code' => $scheduled->plan->code,
                    'name' => $scheduled->plan->name,
                ],
                'starts_at' => $scheduled->starts_at?->toIso8601String(),
                'ends_at' => $scheduled->ends_at?->toIso8601String(),
                'source' => $scheduled->source->value,
            ],
            'entitlements' => $entitlements,
            'remaining_quotas' => $remaining,
        ];
    }
}
