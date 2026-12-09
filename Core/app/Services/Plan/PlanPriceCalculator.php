<?php

namespace App\Services\Plan;

use App\DTO\Plan\PricedPlanPrice;
use App\Enums\PlanDiscountType;
use App\Models\PlanPrice;

class PlanPriceCalculator
{
    public function priced(PlanPrice $price): PricedPlanPrice
    {
        $price->loadMissing('plan');

        $discountType = $price->discount_type ?? PlanDiscountType::None;
        $base = (int) $price->price_irr;

        $discountAmount = match ($discountType) {
            PlanDiscountType::Percentage => (int) min($base, intdiv($base * $price->discount_value, 100)),
            PlanDiscountType::Fixed => (int) min($base, $price->discount_value),
            PlanDiscountType::None => 0,
        };

        $final = $base - $discountAmount;
        $discountPercent = $base > 0 ? (int) round($discountAmount * 100 / $base) : 0;

        return new PricedPlanPrice(
            price: $price,
            baseAmountIrr: $base,
            discountType: $discountType,
            discountValue: (int) $price->discount_value,
            discountAmountIrr: $discountAmount,
            finalAmountIrr: $final,
            discountPercent: $discountPercent,
        );
    }

    /**
     * @param  iterable<PlanPrice>  $prices
     * @return list<PricedPlanPrice>
     */
    public function priceMany(iterable $prices): array
    {
        $result = [];
        foreach ($prices as $price) {
            $result[] = $this->priced($price);
        }

        return $result;
    }
}
