<?php

namespace App\Http\Requests\Api;

use App\DTO\AnonymousLink\AnonymousLinkReplyData;
use App\Enums\MessageContentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AnonymousLinkReplyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content_type' => ['required', Rule::enum(MessageContentType::class)],
            'body' => ['nullable', 'string', 'max:5000'],
            'media_ref' => ['nullable', 'string', 'max:500'],
            'guest_sender_token' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function toDto(): AnonymousLinkReplyData
    {
        return new AnonymousLinkReplyData(
            contentType: MessageContentType::from($this->validated('content_type')),
            body: $this->validated('body'),
            mediaRef: $this->validated('media_ref'),
            guestSenderToken: $this->validated('guest_sender_token'),
        );
    }
}
