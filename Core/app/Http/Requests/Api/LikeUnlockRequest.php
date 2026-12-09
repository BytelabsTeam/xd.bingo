<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

class LikeUnlockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'like_id' => ['required', 'integer', 'exists:member_likes,id'],
        ];
    }

    public function likeId(): int
    {
        return (int) $this->validated('like_id');
    }
}
