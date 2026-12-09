<?php

namespace App\Contracts\Telegram;

interface TelegramMessengerInterface
{
    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendMessage(int|string $chatId, string $text, array $params = []): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendPhoto(int|string $chatId, string $photoFileId, array $params = []): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendVideo(int|string $chatId, string $video, array $params = []): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function forwardMessage(
        int|string $chatId,
        int|string $fromChatId,
        int $messageId,
        array $params = [],
    ): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function answerCallbackQuery(string $callbackQueryId, array $params = []): array;

    /**
     * Telegram sendChatAction — e.g. "typing" while waiting on Core.
     *
     * @return array<string, mixed>
     */
    public function sendChatAction(int|string $chatId, string $action = 'typing'): array;

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function editMessageText(int|string $chatId, int $messageId, string $text, array $params = []): array;

    /**
     * @param  array<string, mixed>  $replyMarkup
     * @return array<string, mixed>
     */
    public function editMessageReplyMarkup(int|string $chatId, int $messageId, array $replyMarkup): array;

    public function deleteMessage(int|string $chatId, int $messageId): array;

    public function pinChatMessage(int|string $chatId, int $messageId): array;

    public function unpinChatMessage(int|string $chatId, int $messageId): array;
}
