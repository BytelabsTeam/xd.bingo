<?php

namespace App\DTO\Plan;

use App\Enums\PlanDiscountType;
use App\Models\PlanPrice;

class PricedPlanPrice
{
    public function __construct(
        public readonly PlanPrice $price,
        public readonly int $baseAmountIrr,
        public readonly PlanDiscountType $discountType,
        public readonly int $discountValue,
        public readonly int $discountAmountIrr,
        public readonly int $finalAmountIrr,
        public readonly int $discountPercent,
    ) {}

    public function isPurchasable(?int $minAmountIrr = null): bool
    {
        $minAmountIrr ??= (int) config('nahsenas.payment.min_amount_irr', 100000);

        return $this->price->is_active
            && $this->price->plan?->is_active === true
            && $this->price->plan?->is_free_tier !== true
            && $this->finalAmountIrr >= $minAmountIrr;
    }
}
