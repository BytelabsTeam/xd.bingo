<?php

namespace App\DTO\Telegram;

use App\Enums\MediaKind;

readonly class TelegramUpdateData
{
    /**
     * @param  array<string, mixed>  $raw
     * @param  array<string, mixed>|null  $from
     * @param  array<string, mixed>|null  $chat
     */
    public function __construct(
        public int $updateId,
        public string $type,
        public string $externalUserId,
        public ?string $text,
        public ?string $callbackQueryId,
        public ?string $callbackData,
        public ?int $messageId,
        public ?int $replyToMessageId,
        public ?string $startPayload,
        public bool $hasUnsupportedMedia,
        public array $raw,
        public ?array $from,
        public ?array $chat,
        public ?string $photoFileId = null,
        public ?string $caption = null,
        public ?string $mediaFileId = null,
        public ?MediaKind $mediaKind = null,
    ) {}
}
