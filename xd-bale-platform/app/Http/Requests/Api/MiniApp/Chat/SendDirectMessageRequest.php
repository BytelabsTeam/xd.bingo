<?php

namespace App\Http\Requests\Api\MiniApp\Chat;

use App\DTO\Chat\SendDirectMessageData;
use App\Enums\MediaKind;
use App\Enums\MessageContentType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SendDirectMessageRequest extends FormRequest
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
            'target_user_id' => ['required', 'integer', 'min:1'],
            'content_type' => ['required', Rule::in([MessageContentType::Text->value, MessageContentType::Media->value])],
            'body' => ['nullable', 'string', 'max:5000', 'required_if:content_type,Text'],
            'media_ref' => ['nullable', 'string', 'max:500', 'required_if:content_type,Media'],
            'media_kind' => ['nullable', Rule::in(MediaKind::values()), 'required_if:content_type,Media'],
            'reply_to_message_id' => ['nullable', 'integer', 'min:1'],
            'reply_to_client_message_id' => ['nullable', 'uuid'],
            'client_message_id' => ['required', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($this->filled('reply_to_message_id') && $this->filled('reply_to_client_message_id')) {
                $validator->errors()->add(
                    'reply_to_client_message_id',
                    'reply_to_message_id and reply_to_client_message_id are mutually exclusive.',
                );
            }
        });
    }

    public function toDto(): SendDirectMessageData
    {
        $mediaKind = $this->filled('media_kind') ? MediaKind::from((string) $this->input('media_kind')) : null;

        return new SendDirectMessageData(
            targetUserId: (int) $this->integer('target_user_id'),
            contentType: MessageContentType::from((string) $this->input('content_type')),
            clientMessageId: (string) $this->input('client_message_id'),
            body: $this->filled('body') ? (string) $this->input('body') : null,
            mediaRef: $this->filled('media_ref') ? (string) $this->input('media_ref') : null,
            mediaKind: $mediaKind,
            replyToMessageId: $this->filled('reply_to_message_id') ? (int) $this->integer('reply_to_message_id') : null,
            replyToClientMessageId: $this->filled('reply_to_client_message_id')
                ? (string) $this->input('reply_to_client_message_id')
                : null,
        );
    }
}
