<?php

namespace App\Services\Conversation;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Telegram\TelegramUpdateData;

class OutboundMessageDispatcher
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function dispatch(TelegramUpdateData $update, HandlerResult $result): void
    {
        foreach ($result->outboundMessages as $message) {
            $chatId = $message['chat_id'] ?? $update->externalUserId;
            $text = (string) ($message['text'] ?? '');
            $params = $message['params'] ?? [];

            $this->telegram->sendMessage($chatId, $text, $params);
        }

        if ($update->callbackQueryId === null) {
            return;
        }

        if ($result->callbackResponse !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId, $result->callbackResponse);

            return;
        }

        if (! $result->answeredCallback) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }
    }
}
