<?php

namespace App\Http\Requests\Api\MiniApp\AnonymousLink;

use Illuminate\Foundation\Http\FormRequest;

class BlockSenderRequest extends FormRequest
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
            'sender_key' => ['required', 'string', 'max:255'],
        ];
    }

    public function senderKey(): string
    {
        return (string) $this->input('sender_key');
    }
}
