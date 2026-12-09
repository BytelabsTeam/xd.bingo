<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use App\Enums\ChatReactionEmoji;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SetReactionRequest extends FormRequest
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
            'emoji' => ['required', 'string', Rule::in(ChatReactionEmoji::values())],
        ];
    }

    public function emoji(): string
    {
        return (string) $this->input('emoji');
    }
}
