<?php

namespace App\Http\Requests\Api;

use App\DTO\DirectRequest\SendDirectRequestData;
use Illuminate\Foundation\Http\FormRequest;

class SendDirectRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'target_user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    public function toDto(): SendDirectRequestData
    {
        return new SendDirectRequestData(
            targetUserId: (int) $this->validated('target_user_id'),
        );
    }
}
