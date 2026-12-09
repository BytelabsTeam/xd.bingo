<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class ChatListMessagesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'session_id' => ['required', 'integer', 'exists:chat_sessions,id'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
            'after_id' => ['nullable', 'integer', 'min:1', 'prohibits:before_id'],
            'before_id' => ['nullable', 'integer', 'min:1', 'prohibits:after_id'],
        ];
    }

    public function perPage(): int
    {
        return (int) $this->validated('per_page', 30);
    }

    public function afterId(): ?int
    {
        $value = $this->validated('after_id');

        return $value !== null ? (int) $value : null;
    }

    public function beforeId(): ?int
    {
        $value = $this->validated('before_id');

        return $value !== null ? (int) $value : null;
    }

    public function page(): int
    {
        return (int) $this->validated('page', 1);
    }
}
