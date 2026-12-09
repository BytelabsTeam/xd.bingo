<?php

namespace App\DTO\AnonymousLink;

use App\Enums\MessageContentType;

readonly class AnonymousLinkSendData
{
    public function __construct(
        public string $slug,
        public MessageContentType $contentType,
        public ?string $body = null,
        public ?string $mediaRef = null,
        public ?string $guestSenderToken = null,
    ) {}
}
