<?php

namespace Tests\Unit\Plan;

use App\Enums\PlanDiscountType;
use App\Enums\PlanDuration;
use App\Models\Plan;
use App\Models\PlanPrice;
use App\Services\Plan\PlanPriceCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanPriceCalculatorTest extends TestCase
{
    use RefreshDatabase;

    public function test_percentage_discount_reduces_final_irr(): void
    {
        $plan = Plan::query()->where('code', 'pro')->firstOrFail();
        $price = PlanPrice::query()
            ->where('plan_id', $plan->id)
            ->where('duration', PlanDuration::OneMonth)
            ->firstOrFail();
        $price->update([
            'price_irr' => 1000000,
            'discount_type' => PlanDiscountType::Percentage,
            'discount_value' => 10,
        ]);

        $priced = app(PlanPriceCalculator::class)->priced($price->refresh());

        $this->assertSame(1000000, $priced->baseAmountIrr);
        $this->assertSame(100000, $priced->discountAmountIrr);
        $this->assertSame(900000, $priced->finalAmountIrr);
        $this->assertSame(10, $priced->discountPercent);
    }
}
