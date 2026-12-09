<?php

namespace App\Http\Requests\Api\Admin;

use Illuminate\Foundation\Http\FormRequest;

class AdminCreateBroadcastRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['nullable', 'string', 'max:255'],
            'body' => ['required', 'string', 'max:4096'],
            'media_ref' => ['nullable', 'string', 'max:512'],
            'segment' => ['nullable', 'array'],
            'segment.inactive_for_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'segment.active_within_days' => ['nullable', 'integer', 'min:1', 'max:3650'],
            'segment.onboarding_completed' => ['nullable', 'boolean'],
            'segment.exclude_banned' => ['nullable', 'boolean'],
            'segment.exclude_deleted' => ['nullable', 'boolean'],
            'segment.exclude_suspended' => ['nullable', 'boolean'],
            'scheduled_at' => ['nullable', 'date'],
        ];
    }
}
