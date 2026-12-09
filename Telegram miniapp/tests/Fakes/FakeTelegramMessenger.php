<?php

namespace Tests\Fakes;

use App\Contracts\Telegram\TelegramMessengerInterface;

/**
 * In-memory {@see TelegramMessengerInterface} that records every call and hands
 * back incrementing message ids, so tests can assert precisely what the bot said
 * and to whom — without touching the network.
 */
class FakeTelegramMessenger implements TelegramMessengerInterface
{
    /** @var list<array{chat_id: int|string, text: string, params: array<string, mixed>, message_id: int}> */
    public array $sent = [];

    /** @var list<array{chat_id: int|string, message_id: int, text: string, params: array<string, mixed>}> */
    public array $edited = [];

    /** @var list<array{callback_query_id: string, params: array<string, mixed>}> */
    public array $answered = [];

    /** @var list<array{chat_id: int|string, message_id: int}> */
    public array $deleted = [];

    /** @var list<array{chat_id: int|string, action: string}> */
    public array $actions = [];

    /** @var list<array{chat_id: int|string, message_id: int, reply_markup: array<string, mixed>}> */
    public array $editedMarkups = [];

    private int $nextMessageId = 1000;

    public function sendMessage(int|string $chatId, string $text, array $params = []): array
    {
        $messageId = $this->nextMessageId++;

        $this->sent[] = [
            'chat_id' => $chatId,
            'text' => $text,
            'params' => $params,
            'message_id' => $messageId,
        ];

        return ['message_id' => $messageId];
    }

    public function sendPhoto(int|string $chatId, string $photoFileId, array $params = []): array
    {
        $messageId = $this->nextMessageId++;

        $this->sent[] = [
            'chat_id' => $chatId,
            'text' => (string) ($params['caption'] ?? ''),
            'params' => array_merge($params, ['photo' => $photoFileId]),
            'message_id' => $messageId,
            'type' => 'photo',
        ];

        return ['message_id' => $messageId];
    }

    public function sendVideo(int|string $chatId, string $video, array $params = []): array
    {
        $messageId = $this->nextMessageId++;

        $this->sent[] = [
            'chat_id' => $chatId,
            'text' => (string) ($params['caption'] ?? ''),
            'params' => array_merge($params, ['video' => $video]),
            'message_id' => $messageId,
            'type' => 'video',
        ];

        return ['message_id' => $messageId];
    }

    public function forwardMessage(
        int|string $chatId,
        int|string $fromChatId,
        int $messageId,
        array $params = [],
    ): array {
        $newId = $this->nextMessageId++;

        $this->sent[] = [
            'chat_id' => $chatId,
            'text' => '',
            'params' => array_merge($params, [
                'from_chat_id' => $fromChatId,
                'message_id' => $messageId,
            ]),
            'message_id' => $newId,
            'type' => 'forward',
        ];

        return ['message_id' => $newId];
    }

    public function answerCallbackQuery(string $callbackQueryId, array $params = []): array
    {
        $this->answered[] = [
            'callback_query_id' => $callbackQueryId,
            'params' => $params,
        ];

        return ['ok' => true];
    }

    public function sendChatAction(int|string $chatId, string $action = 'typing'): array
    {
        $this->actions[] = [
            'chat_id' => $chatId,
            'action' => $action,
        ];

        return ['ok' => true];
    }

    public function editMessageText(int|string $chatId, int $messageId, string $text, array $params = []): array
    {
        $this->edited[] = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'text' => $text,
            'params' => $params,
        ];

        return ['message_id' => $messageId];
    }

    public function editMessageReplyMarkup(int|string $chatId, int $messageId, array $replyMarkup): array
    {
        $this->editedMarkups[] = [
            'chat_id' => $chatId,
            'message_id' => $messageId,
            'reply_markup' => $replyMarkup,
        ];

        return ['message_id' => $messageId];
    }

    public function deleteMessage(int|string $chatId, int $messageId): array
    {
        $this->deleted[] = ['chat_id' => $chatId, 'message_id' => $messageId];

        return ['ok' => true];
    }

    public function pinChatMessage(int|string $chatId, int $messageId): array
    {
        return ['ok' => true];
    }

    public function unpinChatMessage(int|string $chatId, int $messageId): array
    {
        return ['ok' => true];
    }

    /**
     * @return list<array{chat_id: int|string, text: string, params: array<string, mixed>, message_id: int}>
     */
    public function messagesTo(int|string $chatId): array
    {
        return array_values(array_filter(
            $this->sent,
            static fn (array $m): bool => (string) $m['chat_id'] === (string) $chatId,
        ));
    }

    public function lastSent(): ?array
    {
        return $this->sent === [] ? null : $this->sent[array_key_last($this->sent)];
    }
}
