<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\PlanDiscountType;
use App\Enums\PlanDuration;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminPlanPriceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'duration' => ['required', Rule::enum(PlanDuration::class)],
            'price_irr' => ['required', 'integer', 'min:0'],
            'discount_type' => ['sometimes', Rule::enum(PlanDiscountType::class)],
            'discount_value' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer'],
        ];
    }
}
