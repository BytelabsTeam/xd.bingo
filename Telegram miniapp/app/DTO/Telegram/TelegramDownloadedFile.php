<?php

namespace App\DTO\Telegram;

readonly class TelegramDownloadedFile
{
    public function __construct(
        public string $contents,
        public string $mimeType,
        public string $fileName,
    ) {}
}
