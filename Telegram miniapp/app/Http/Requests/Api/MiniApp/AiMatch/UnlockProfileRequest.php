<?php

namespace App\Http\Requests\Api\MiniApp\AiMatch;

use Illuminate\Foundation\Http\FormRequest;

class UnlockProfileRequest extends FormRequest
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
            'candidate_user_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function candidateUserId(): int
    {
        return (int) $this->input('candidate_user_id');
    }
}
