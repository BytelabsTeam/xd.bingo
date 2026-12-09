<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use Illuminate\Foundation\Http\FormRequest;

class UpdateChatPresenceRequest extends FormRequest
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
            'session_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function sessionId(): int
    {
        return (int) $this->input('session_id');
    }
}
