<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class AiMatchUnlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'candidate_user_id' => ['required', 'integer', 'exists:users,id'],
        ];
    }

    public function candidateUserId(): int
    {
        return (int) $this->validated('candidate_user_id');
    }
}
