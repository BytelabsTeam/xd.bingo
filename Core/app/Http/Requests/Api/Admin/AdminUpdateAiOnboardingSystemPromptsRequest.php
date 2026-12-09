<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminUpdateAiOnboardingSystemPromptsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'location' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'extract_self_soft' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'extract_desired_appearance' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'extract_desired_soft' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'profile_text_self_analysis' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'profile_text_desired_analysis' => ['sometimes', 'nullable', 'string', 'max:20000'],
        ];
    }
}
