<?php

namespace App\DTO\DirectChat;

use App\Enums\MediaKind;
use App\Enums\MessageContentType;

readonly class SendDirectChatMessageData
{
    public function __construct(
        public int $targetUserId,
        public MessageContentType $contentType,
        public ?string $body = null,
        public ?string $mediaRef = null,
        public ?MediaKind $mediaKind = null,
        public ?int $replyToMessageId = null,
        public ?string $clientMessageId = null,
        public ?string $replyToClientMessageId = null,
    ) {}
}
