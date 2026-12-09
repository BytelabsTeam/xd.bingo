<?php

namespace App\Http\Requests\Api\MiniApp\AiOnboarding;

use Illuminate\Foundation\Http\FormRequest;

class SendOnboardingMessageRequest extends FormRequest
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
            'message' => ['required', 'string', 'max:5000'],
        ];
    }

    public function message(): string
    {
        return (string) $this->input('message');
    }
}
