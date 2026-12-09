<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminBroadcastPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'segment' => ['nullable', 'array'],
            'segment.inactive_for_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'segment.active_within_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'segment.onboarding_completed' => ['nullable', 'boolean'],
            'segment.exclude_banned' => ['nullable', 'boolean'],
            'segment.exclude_deleted' => ['nullable', 'boolean'],
            'segment.exclude_suspended' => ['nullable', 'boolean'],
        ];
    }
}
