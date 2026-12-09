<?php

namespace App\Http\Requests\Api\Admin;

use App\Enums\Platform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdminOtpVerifyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'external_user_id' => ['required', 'string', 'max:64'],
            'code' => ['required', 'string', 'size:5'],
            'platform' => ['sometimes', 'string', Rule::enum(Platform::class)],
        ];
    }

    public function platform(): Platform
    {
        $raw = $this->validated('platform') ?? Platform::Telegram;

        return $raw instanceof Platform ? $raw : Platform::from((string) $raw);
    }
}
