<?php

namespace App\Http\Requests\Api\MiniApp\Settings;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'preferences' => ['sometimes', 'array'],
            'preferences.online_status_visibility' => ['sometimes', 'string', Rule::in(['Everybody', 'Nobody'])],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toCorePayload(): array
    {
        $payload = [];
        if ($this->filled('preferences')) {
            $payload['preferences'] = $this->input('preferences');
        }

        return $payload;
    }
}
