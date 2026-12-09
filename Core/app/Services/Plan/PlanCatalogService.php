<?php

namespace App\Services\Plan;

use App\DTO\Plan\PricedPlanPrice;
use App\Models\Plan;
use App\Models\PlanPrice;
use Illuminate\Database\Eloquent\Collection;

class PlanCatalogService
{
    public function __construct(
        private readonly PlanPriceCalculator $pricing,
    ) {}

    /**
     * @return Collection<int, Plan>
     */
    public function purchasablePlans(): Collection
    {
        return Plan::query()
            ->where('is_active', true)
            ->where('is_free_tier', false)
            ->with(['prices' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return Collection<int, Plan>
     */
    public function allPlans(): Collection
    {
        return Plan::query()
            ->with(['prices' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'entitlements'])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function freeTier(): Plan
    {
        return Plan::query()
            ->where('is_free_tier', true)
            ->with('entitlements')
            ->firstOrFail();
    }

    public function findByCode(string $code): ?Plan
    {
        return Plan::query()->where('code', $code)->first();
    }

    public function findPrice(int $id): ?PlanPrice
    {
        return PlanPrice::query()->with('plan')->find($id);
    }

    /**
     * @return list<PricedPlanPrice>
     */
    public function pricedPricesFor(Plan $plan, bool $activeOnly = true): array
    {
        $query = $plan->prices()->orderBy('sort_order')->orderBy('id');
        if ($activeOnly) {
            $query->where('is_active', true);
        }

        return $this->pricing->priceMany($query->get());
    }

    public function priced(PlanPrice $price): PricedPlanPrice
    {
        return $this->pricing->priced($price);
    }
}
