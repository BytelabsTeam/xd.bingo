<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\PlanAccess;
use App\Enums\PlanFeatureKey;
use App\Enums\PlanQuotaPeriod;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminPlanEntitlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'feature_key' => ['required', Rule::enum(PlanFeatureKey::class)],
            'access' => ['required', Rule::enum(PlanAccess::class)],
            'quota_limit' => ['nullable', 'integer', 'min:0'],
            'quota_period' => ['sometimes', Rule::enum(PlanQuotaPeriod::class)],
            'limits_by_gender' => ['nullable', 'array'],
            'limits_by_gender.Male' => ['nullable', 'integer', 'min:0'],
            'limits_by_gender.Female' => ['nullable', 'integer', 'min:0'],
            'limits_by_gender.Other' => ['nullable', 'integer', 'min:0'],
        ];
    }
}
