<?php

namespace App\Services\Telegram;

class TelegramKeyboardBuilder
{
    /**
     * @param  list<list<string|array{text: string, web_app?: array{url: string}}>>  $rows
     * @return array<string, mixed>
     */
    public function replyKeyboard(array $rows, bool $oneTime = false): array
    {
        return [
            'keyboard' => array_map(
                fn (array $row) => array_map(fn (string|array $button) => $this->replyButton($button), $row),
                $rows,
            ),
            'resize_keyboard' => true,
            // false → user can collapse the keyboard with Telegram's chevron.
            // true keeps it pinned and blocks collapsing.
            'is_persistent' => false,
            'one_time_keyboard' => $oneTime,
        ];
    }

    /**
     * @return array{text: string, web_app: array{url: string}}
     */
    public function webAppButton(string $label, string $url): array
    {
        return $this->webAppInlineButton($label, $url);
    }

    /**
     * @return array{text: string, web_app: array{url: string}}
     */
    public function webAppInlineButton(string $label, string $url): array
    {
        return [
            'text' => $label,
            'web_app' => ['url' => $url],
        ];
    }

    /**
     * @param  string|array{text: string, web_app?: array{url: string}}  $button
     * @return array{text: string, web_app?: array{url: string}}
     */
    protected function replyButton(string|array $button): array
    {
        if (is_string($button)) {
            return ['text' => $button];
        }

        return $button;
    }

    public function removeReplyKeyboard(): array
    {
        return ['remove_keyboard' => true];
    }

    /**
     * @param  list<list<array{text: string, callback_data?: string, web_app?: array{url: string}}>>  $rows
     * @return array<string, mixed>
     */
    public function inlineKeyboard(array $rows): array
    {
        foreach ($rows as $row) {
            foreach ($row as $button) {
                if (! isset($button['callback_data'])) {
                    continue;
                }

                $bytes = strlen((string) $button['callback_data']);

                if ($bytes > (int) config('telegram.callback_data_max_bytes', 64)) {
                    throw new \InvalidArgumentException('callback_data exceeds 64 bytes.');
                }
            }
        }

        return ['inline_keyboard' => $rows];
    }

    public function forceReply(?string $placeholder = null): array
    {
        $payload = ['force_reply' => true];

        if ($placeholder !== null) {
            $payload['input_field_placeholder'] = mb_substr($placeholder, 0, 64);
        }

        return $payload;
    }
}
