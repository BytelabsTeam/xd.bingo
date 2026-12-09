<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AnonymousLinkBlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'blocked_user_id' => ['nullable', 'integer', 'exists:users,id', 'required_without:guest_sender_token'],
            'guest_sender_token' => ['nullable', 'string', 'max:64', 'required_without:blocked_user_id'],
        ];
    }
}
