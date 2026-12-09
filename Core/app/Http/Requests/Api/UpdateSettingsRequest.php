<?php

namespace App\Http\Requests\Api;

use App\DTO\Settings\UpdateMemberPreferencesData;
use App\Enums\OnlineStatusVisibility;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array'],
            'preferences.online_status_visibility' => [
                'sometimes',
                'string',
                Rule::enum(OnlineStatusVisibility::class),
            ],
            'preferences.break_enabled' => ['sometimes', 'boolean'],
        ];
    }

    public function toDto(): UpdateMemberPreferencesData
    {
        return new UpdateMemberPreferencesData(
            preferences: $this->validated('preferences'),
        );
    }
}
