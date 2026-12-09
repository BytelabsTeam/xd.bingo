<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminPreviewAiOnboardingStepRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'step_key' => ['required', 'string', 'exists:ai_onboarding_steps,key'],
            'locale' => ['sometimes', Rule::in(['fa', 'en'])],
            'field' => ['sometimes', 'nullable', 'string', 'max:64'],
            'sample_display_name' => ['sometimes', 'string', 'max:64'],
            'sample_estimate' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ];
    }
}
