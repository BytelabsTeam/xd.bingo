<?php

namespace App\Http\Requests\Api\MiniApp\AiOnboarding;

use Illuminate\Foundation\Http\FormRequest;

class MatchFeedbackRequest extends FormRequest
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
            'candidate_id' => ['required', 'integer', 'min:1'],
            'liked' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'max:1000'],
        ];
    }

    public function candidateId(): int
    {
        return (int) $this->input('candidate_id');
    }

    public function liked(): bool
    {
        return (bool) $this->boolean('liked');
    }

    public function reason(): string
    {
        return (string) $this->input('reason');
    }
}
