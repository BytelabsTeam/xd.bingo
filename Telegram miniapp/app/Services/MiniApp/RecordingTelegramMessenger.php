<?php

namespace App\Services\MiniApp;

use App\Contracts\Telegram\TelegramMessengerInterface;

class RecordingTelegramMessenger implements TelegramMessengerInterface
{
    /** @var list<array<string, mixed>> */
    private array $messages = [];

    /** @var list<array<string, mixed>> */
    private array $callbackAnswers = [];

    public function __construct(
        private readonly TelegramMessengerInterface $inner,
    ) {}

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendMessage(int|string $chatId, string $text, array $params = []): array
    {
        $this->messages[] = [
            'type' => 'message',
            'chat_id' => (string) $chatId,
            'text' => $text,
            'params' => $params,
        ];

        return $this->inner->sendMessage($chatId, $text, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendPhoto(int|string $chatId, string $photoFileId, array $params = []): array
    {
        $this->messages[] = [
            'type' => 'photo',
            'chat_id' => (string) $chatId,
            'photo' => $photoFileId,
            'params' => $params,
        ];

        return $this->inner->sendPhoto($chatId, $photoFileId, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function sendVideo(int|string $chatId, string $video, array $params = []): array
    {
        $this->messages[] = [
            'type' => 'video',
            'chat_id' => (string) $chatId,
            'video' => $video,
            'params' => $params,
        ];

        return $this->inner->sendVideo($chatId, $video, $params);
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
        $this->messages[] = [
            'type' => 'forward',
            'chat_id' => (string) $chatId,
            'from_chat_id' => (string) $fromChatId,
            'message_id' => $messageId,
            'params' => $params,
        ];

        return $this->inner->forwardMessage($chatId, $fromChatId, $messageId, $params);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function answerCallbackQuery(string $callbackQueryId, array $params = []): array
    {
        $this->callbackAnswers[] = [
            'callback_query_id' => $callbackQueryId,
            'params' => $params,
        ];

        return $this->inner->answerCallbackQuery($callbackQueryId, $params);
    }

    public function sendChatAction(int|string $chatId, string $action = 'typing'): array
    {
        return $this->inner->sendChatAction($chatId, $action);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function editMessageText(int|string $chatId, int $messageId, string $text, array $params = []): array
    {
        return $this->inner->editMessageText($chatId, $messageId, $text, $params);
    }

    public function editMessageReplyMarkup(int|string $chatId, int $messageId, array $replyMarkup): array
    {
        return $this->inner->editMessageReplyMarkup($chatId, $messageId, $replyMarkup);
    }

    public function deleteMessage(int|string $chatId, int $messageId): array
    {
        return $this->inner->deleteMessage($chatId, $messageId);
    }

    public function pinChatMessage(int|string $chatId, int $messageId): array
    {
        return $this->inner->pinChatMessage($chatId, $messageId);
    }

    public function unpinChatMessage(int|string $chatId, int $messageId): array
    {
        return $this->inner->unpinChatMessage($chatId, $messageId);
    }

    /** @return list<array<string, mixed>> */
    public function messages(): array
    {
        return $this->messages;
    }

    /** @return list<array<string, mixed>> */
    public function callbackAnswers(): array
    {
        return $this->callbackAnswers;
    }
}
