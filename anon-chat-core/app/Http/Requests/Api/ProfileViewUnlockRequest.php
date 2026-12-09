<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ProfileViewUnlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'profile_view_id' => ['required', 'integer', 'exists:member_profile_views,id'],
        ];
    }

    public function profileViewId(): int
    {
        return (int) $this->validated('profile_view_id');
    }
}
