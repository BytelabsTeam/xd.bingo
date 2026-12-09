<?php

namespace App\Http\Requests\Api;

use App\DTO\Chat\ShareProfileData;
use Illuminate\Foundation\Http\FormRequest;

class ChatShareProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => ['required', 'integer', 'exists:chat_sessions,id'],
        ];
    }

    public function toDto(): ShareProfileData
    {
        return new ShareProfileData(
            sessionId: (int) $this->validated('session_id'),
        );
    }
}
