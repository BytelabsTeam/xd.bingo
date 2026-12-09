<?php

namespace App\DTO\Chat;

use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;

/**
 * Validated payload for sending a message into an existing chat session.
 * Mirrors core's POST /api/chat/messages contract (2.13: required client_message_id).
 */
readonly class SendMessageData
{
    public function __construct(
        public int $sessionId,
        public MessageContentType $contentType,
        public string $clientMessageId,
        public ?string $body = null,
        public ?string $mediaRef = null,
        public ?MediaKind $mediaKind = null,
        public ?int $replyToMessageId = null,
        public ?string $replyToClientMessageId = null,
        public ?MediaViewMode $mediaViewMode = null,
        public ?int $mediaViewDurationSeconds = null,
    ) {}

    /**
     * Build the core API payload, omitting null/empty optional fields.
     *
     * @return array<string, mixed>
     */
    public function toCorePayload(): array
    {
        $payload = [
            'session_id' => $this->sessionId,
            'content_type' => $this->contentType->value,
            'client_message_id' => $this->clientMessageId,
        ];

        if ($this->body !== null && $this->body !== '') {
            $payload['body'] = $this->body;
        }

        if ($this->mediaRef !== null) {
            $payload['media_ref'] = $this->mediaRef;
        }

        if ($this->mediaKind !== null) {
            $payload['media_kind'] = $this->mediaKind->value;
        }

        if ($this->replyToClientMessageId !== null && $this->replyToClientMessageId !== '') {
            $payload['reply_to_client_message_id'] = $this->replyToClientMessageId;
        } elseif ($this->replyToMessageId !== null) {
            $payload['reply_to_message_id'] = $this->replyToMessageId;
        }

        if ($this->mediaViewMode !== null && $this->mediaViewMode->isRestricted()) {
            $payload['media_view_mode'] = $this->mediaViewMode->value;

            if ($this->mediaViewDurationSeconds !== null) {
                $payload['media_view_duration_seconds'] = $this->mediaViewDurationSeconds;
            }
        }

        return $payload;
    }
}
