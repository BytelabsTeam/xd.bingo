<?php

namespace App\Http\Requests\Api;

use App\DTO\AnonymousLink\AnonymousLinkSendData;
use App\Enums\MessageContentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnonymousLinkSendRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'slug' => ['required', 'string', 'max:32'],
            'content_type' => ['required', Rule::enum(MessageContentType::class)],
            'body' => ['nullable', 'string', 'max:5000'],
            'media_ref' => ['nullable', 'string', 'max:500'],
            'guest_sender_token' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function toDto(): AnonymousLinkSendData
    {
        return new AnonymousLinkSendData(
            slug: $this->validated('slug'),
            contentType: MessageContentType::from($this->validated('content_type')),
            body: $this->validated('body'),
            mediaRef: $this->validated('media_ref'),
            guestSenderToken: $this->validated('guest_sender_token'),
        );
    }
}
