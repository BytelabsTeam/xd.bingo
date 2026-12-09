<?php

namespace App\Http\Resources;

use App\DTO\Plan\PricedPlanPrice;
use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlanCatalogResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var Plan $plan */
        $plan = $this->resource['plan'];
        /** @var list<PricedPlanPrice> $prices */
        $prices = $this->resource['prices'];

        return [
            'id' => $plan->id,
            'code' => $plan->code,
            'name' => $plan->name,
            'description' => $plan->description,
            'is_free_tier' => $plan->is_free_tier,
            'is_active' => $plan->is_active,
            'sort_order' => $plan->sort_order,
            'prices' => array_map(static function (PricedPlanPrice $priced): array {
                return [
                    'id' => $priced->price->id,
                    'duration' => $priced->price->duration->value,
                    'discount_type' => $priced->discountType->value,
                    'discount_value' => $priced->discountValue,
                    'discount_percent' => $priced->discountPercent,
                    'base_price_irr' => $priced->baseAmountIrr,
                    'discount_amount_irr' => $priced->discountAmountIrr,
                    'price_irr' => $priced->finalAmountIrr,
                    'is_purchasable' => $priced->isPurchasable(),
                    'is_active' => $priced->price->is_active,
                    'sort_order' => $priced->price->sort_order,
                ];
            }, $prices),
            'entitlements' => $this->resource['entitlements'] ?? [],
        ];
    }
}
