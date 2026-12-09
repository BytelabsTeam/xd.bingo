<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AiOnboardingMatchFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'candidate_id' => ['required', 'integer', 'exists:users,id'],
            'liked' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
