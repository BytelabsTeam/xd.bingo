<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use Illuminate\Foundation\Http\FormRequest;

class MarkReadRequest extends FormRequest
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
            'last_read_message_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function lastReadMessageId(): int
    {
        return (int) $this->input('last_read_message_id');
    }
}
