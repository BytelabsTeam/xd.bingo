<?php

namespace App\Services\Telegram;

class TelegramMessageSplitter
{
    public function __construct(
        private readonly int $maxLength = 4096,
    ) {}

    /**
     * @return list<string>
     */
    public function split(string $text): array
    {
        $text = trim($text);

        if ($text === '') {
            return [];
        }

        if (mb_strlen($text) <= $this->maxLength) {
            return [$text];
        }

        $chunks = [];
        $offset = 0;
        $length = mb_strlen($text);

        while ($offset < $length) {
            $chunks[] = mb_substr($text, $offset, $this->maxLength);
            $offset += $this->maxLength;
        }

        return $chunks;
    }
}
