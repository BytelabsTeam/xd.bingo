<?php

namespace App\DTO\Chat;

use App\Enums\MediaKind;
use App\Enums\MessageContentType;

/**
 * Validated payload for an instant direct message (find-or-create DirectChat).
 * Mirrors core's POST /api/direct-chat/messages contract (2.13).
 */
readonly class SendDirectMessageData
{
    public function __construct(
        public int $targetUserId,
        public MessageContentType $contentType,
        public string $clientMessageId,
        public ?string $body = null,
        public ?string $mediaRef = null,
        public ?MediaKind $mediaKind = null,
        public ?int $replyToMessageId = null,
        public ?string $replyToClientMessageId = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toCorePayload(): array
    {
        $payload = [
            'target_user_id' => $this->targetUserId,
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

        return $payload;
    }
}
