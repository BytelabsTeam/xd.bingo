<?php

namespace App\DTO\Chat;

use App\Enums\MediaKind;
use App\Enums\MediaViewMode;
use App\Enums\MessageContentType;

readonly class MessagePayload
{
    public function __construct(
        public MessageContentType $contentType,
        public ?string $body = null,
        public ?string $mediaRef = null,
        public ?MediaKind $mediaKind = null,
        public ?int $replyToMessageId = null,
        public MediaViewMode $mediaViewMode = MediaViewMode::Normal,
        public ?int $mediaViewDurationSeconds = null,
        public ?string $clientMessageId = null,
        public ?string $replyToClientMessageId = null,
    ) {}
}
