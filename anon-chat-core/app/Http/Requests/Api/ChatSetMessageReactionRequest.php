<?php

namespace App\Http\Requests\Api;

use App\Enums\ChatReactionEmoji;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ChatSetMessageReactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'emoji' => ['required', Rule::enum(ChatReactionEmoji::class)],
        ];
    }
}
