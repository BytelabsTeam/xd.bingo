<?php

namespace App\Http\Requests\Api\MiniApp\ChatRequest;

use Illuminate\Foundation\Http\FormRequest;

class SendChatRequestRequest extends FormRequest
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
            'recipient_user_id' => ['required', 'integer'],
        ];
    }

    public function recipientUserId(): int
    {
        return (int) $this->input('recipient_user_id');
    }
}
