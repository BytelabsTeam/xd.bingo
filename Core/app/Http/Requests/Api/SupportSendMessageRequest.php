<?php

namespace App\Http\Requests\Api;

use App\DTO\Chat\MessagePayload;
use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;
use App\Services\Chat\ChatMediaService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupportSendMessageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content_type' => ['required', Rule::enum(MessageContentType::class)],
            'body' => ['required_if:content_type,Text', 'nullable', 'string', 'max:5000'],
            'media_ref' => [
                'required_if:content_type,Media',
                'nullable',
                'string',
                'max:500',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || $value === '') {
                        return;
                    }

                    $service = app(ChatMediaService::class);

                    if (! $service->isValidRef($value) || ! $service->exists($value)) {
                        $fail('The selected media reference is invalid.');
                    }
                },
            ],
            'media_kind' => ['required_if:content_type,Media', 'nullable', Rule::enum(MediaKind::class)],
            'media_view_mode' => ['sometimes', 'nullable', Rule::enum(MediaViewMode::class)],
            'media_view_duration_seconds' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:300'],
            'reply_to_message_id' => [
                'sometimes',
                'nullable',
                'integer',
                'exists:chat_messages,id',
                'prohibits:reply_to_client_message_id',
            ],
            'reply_to_client_message_id' => [
                'sometimes',
                'nullable',
                'string',
                'uuid',
                'max:64',
                'prohibits:reply_to_message_id',
            ],
            'client_message_id' => ['required', 'string', 'uuid', 'max:64'],
        ];
    }

    public function toDto(): MessagePayload
    {
        $validated = $this->validated();

        return new MessagePayload(
            contentType: MessageContentType::from($validated['content_type']),
            body: $validated['body'] ?? null,
            mediaRef: $validated['media_ref'] ?? null,
            mediaKind: isset($validated['media_kind'])
                ? MediaKind::from($validated['media_kind'])
                : null,
            replyToMessageId: $validated['reply_to_message_id'] ?? null,
            mediaViewMode: isset($validated['media_view_mode'])
                ? MediaViewMode::from($validated['media_view_mode'])
                : MediaViewMode::Normal,
            mediaViewDurationSeconds: $validated['media_view_duration_seconds'] ?? null,
            clientMessageId: $validated['client_message_id'] ?? null,
            replyToClientMessageId: $validated['reply_to_client_message_id'] ?? null,
        );
    }
}
