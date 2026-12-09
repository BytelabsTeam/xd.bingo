<?php

namespace App\Http\Requests\Api;

use App\DTO\Settings\UpdateMemberPreferencesData;
use Illuminate\Foundation\Http\FormRequest;

class UpdateNotificationPreferencesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'preferences' => ['required', 'array'],
        ];
    }

    public function toDto(): UpdateMemberPreferencesData
    {
        return new UpdateMemberPreferencesData(
            preferences: $this->validated('preferences'),
        );
    }
}
