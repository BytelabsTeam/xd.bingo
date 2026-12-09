<?php

namespace App\Services\Admin;

use App\Enums\PlanAccess;
use App\Enums\PlanDiscountType;
use App\Enums\PlanDuration;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use App\Enums\SubscriptionSource;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\PlanCatalogResource;
use App\Models\Plan;
use App\Models\PlanEntitlement;
use App\Models\PlanPrice;
use App\Models\User;
use App\Services\Plan\PlanCatalogService;
use App\Services\Plan\PlanEntitlementService;
use App\Services\Plan\PlanGateService;
use App\Services\Plan\SubscriptionActivationService;
use App\Support\ApiErrorCode;
use Carbon\CarbonInterface;

class AdminPlanService
{
    public function __construct(
        private readonly PlanCatalogService $catalog,
        private readonly PlanEntitlementService $entitlements,
        private readonly PlanGateService $gate,
        private readonly SubscriptionActivationService $activation,
    ) {}

    /** @return list<array<string, mixed>> */
    public function list(): array
    {
        $payload = [];
        foreach ($this->catalog->allPlans() as $plan) {
            $payload[] = (new PlanCatalogResource([
                'plan' => $plan,
                'prices' => $this->catalog->pricedPricesFor($plan, activeOnly: false),
                'entitlements' => $this->entitlements->mapForPlan($plan),
            ]))->resolve();
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function updatePlan(Plan $plan, array $data): array
    {
        if ($plan->is_free_tier && array_key_exists('is_free_tier', $data) && ! $data['is_free_tier']) {
            throw new BusinessRuleException('The free tier plan cannot be unset.', ApiErrorCode::PlanInactive);
        }

        $plan->update(array_filter([
            'name' => $data['name'] ?? null,
            'description' => $data['description'] ?? null,
            'is_active' => $data['is_active'] ?? null,
            'sort_order' => $data['sort_order'] ?? null,
        ], static fn ($value): bool => $value !== null));

        return $this->show($plan->refresh());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertPrice(Plan $plan, array $data): array
    {
        if ($plan->is_free_tier) {
            throw new BusinessRuleException('The free tier cannot be purchased.', ApiErrorCode::PlanInactive);
        }

        $price = PlanPrice::query()->updateOrCreate(
            [
                'plan_id' => $plan->id,
                'duration' => PlanDuration::from($data['duration']),
            ],
            [
                'price_irr' => (int) $data['price_irr'],
                'discount_type' => PlanDiscountType::from($data['discount_type'] ?? PlanDiscountType::None->value),
                'discount_value' => (int) ($data['discount_value'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => (int) ($data['sort_order'] ?? 0),
            ],
        );

        return $this->show($plan->refresh());
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function upsertEntitlement(Plan $plan, array $data): array
    {
        $feature = PlanFeatureKey::from($data['feature_key']);
        PlanEntitlement::query()->updateOrCreate(
            [
                'plan_id' => $plan->id,
                'feature_key' => $feature,
            ],
            [
                'access' => PlanAccess::from($data['access']),
                'quota_limit' => $data['quota_limit'] ?? null,
                'quota_period' => PlanQuotaPeriod::from($data['quota_period'] ?? $feature->defaultQuotaPeriod()->value),
                'limits_by_gender' => $data['limits_by_gender'] ?? null,
            ],
        );

        return $this->show($plan->refresh());
    }

    public function grant(User $member, Plan $plan, CarbonInterface $endsAt, User $admin, ?string $note = null): array
    {
        $this->activation->grant(
            $member,
            $plan,
            $endsAt,
            SubscriptionSource::Admin,
            $admin,
            null,
            array_filter(['note' => $note]),
        );

        return $this->gate->snapshot($member);
    }

    public function revoke(User $member, ?string $reason = null): array
    {
        $this->activation->revoke($member, $reason);

        return $this->gate->snapshot($member);
    }

    public function memberSnapshot(User $member): array
    {
        return $this->gate->snapshot($member);
    }

    /** @return array<string, mixed> */
    public function show(Plan $plan): array
    {
        $plan->load(['prices', 'entitlements']);

        return (new PlanCatalogResource([
            'plan' => $plan,
            'prices' => $this->catalog->pricedPricesFor($plan, activeOnly: false),
            'entitlements' => $this->entitlements->mapForPlan($plan),
        ]))->resolve();
    }
}
