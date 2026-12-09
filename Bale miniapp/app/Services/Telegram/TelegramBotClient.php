<?php

namespace App\Services\Telegram;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;

class TelegramBotClient implements TelegramMessengerInterface
{
    public function __construct(
        private readonly TelegramApiClientInterface $api,
        private readonly TelegramMessageSplitter $splitter,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendMessage(int|string $chatId, string $text, array $params = []): array
    {
        $results = [];

        foreach ($this->splitter->split($text) as $index => $chunk) {
            $chunkParams = $index === 0
                ? $params
                : $this->withoutReplyParams($params);

            $results[] = $this->api->request('sendMessage', array_merge($chunkParams, [
                'chat_id' => $chatId,
                'text' => $chunk,
            ]));
        }

        return $results[0] ?? [];
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendPhoto(int|string $chatId, string $photoFileId, array $params = []): array
    {
        return $this->api->request('sendPhoto', array_merge($params, [
            'chat_id' => $chatId,
            'photo' => $photoFileId,
        ]));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendVideo(int|string $chatId, string $video, array $params = []): array
    {
        return $this->api->request('sendVideo', array_merge($params, [
            'chat_id' => $chatId,
            'video' => $video,
        ]));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function forwardMessage(
        int|string $chatId,
        int|string $fromChatId,
        int $messageId,
        array $params = [],
    ): array {
        return $this->api->request('forwardMessage', array_merge($params, [
            'chat_id' => $chatId,
            'from_chat_id' => $fromChatId,
            'message_id' => $messageId,
        ]));
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function editMessageText(int|string $chatId, int $messageId, string $text, array $params = []): array
    {
        return $this->api->request('editMessageText', array_merge($params, [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => mb_substr($text, 0, config('telegram.message_max_length', 4096)),
        ]));
    }

    /**
     * @param  array<string, mixed>  $replyMarkup
     * @return array<string, mixed>
     */
    public function editMessageReplyMarkup(int|string $chatId, int $messageId, array $replyMarkup): array
    {
        return $this->api->request('editMessageReplyMarkup', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => $replyMarkup,
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function answerCallbackQuery(string $callbackQueryId, array $params = []): array
    {
        return $this->api->request('answerCallbackQuery', array_merge($params, [
            'callback_query_id' => $callbackQueryId,
        ]));
    }

    public function sendChatAction(int|string $chatId, string $action = 'typing'): array
    {
        return $this->api->request('sendChatAction', [
            'chat_id' => $chatId,
            'action' => $action,
        ]);
    }

    public function deleteMessage(int|string $chatId, int $messageId): array
    {
        return $this->api->request('deleteMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
    }

    public function pinChatMessage(int|string $chatId, int $messageId): array
    {
        return $this->api->request('pinChatMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
    }

    public function unpinChatMessage(int|string $chatId, int $messageId): array
    {
        return $this->api->request('unpinChatMessage', [
            'chat_id' => $chatId,
            'message_id' => $messageId,
        ]);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function withoutReplyParams(array $params): array
    {
        unset($params['reply_parameters'], $params['reply_to_message_id']);

        return $params;
    }
}
