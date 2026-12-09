<?php

namespace App\DTO\AnonymousLink;

use App\Enums\MessageContentType;

readonly class AnonymousLinkReplyData
{
    public function __construct(
        public MessageContentType $contentType,
        public ?string $body = null,
        public ?string $mediaRef = null,
        public ?string $guestSenderToken = null,
    ) {}
}
