<?php

namespace App\Services\Telegram;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;

class ChatRequestNotificationService
{
    private const CONTEXT_KEY = 'chat_request_message_ids';

    public function __construct(
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
    ) {}

    public function remember(string $externalUserId, int $requestId, int $messageId): void
    {
        if ($requestId <= 0 || $messageId <= 0) {
            return;
        }

        $conversation = $this->conversations->firstOrCreate($externalUserId);
        $context = $conversation->contextDto();
        $map = $context->get(self::CONTEXT_KEY, []);

        if (! is_array($map)) {
            $map = [];
        }

        $map[(string) $requestId] = $messageId;

        $this->conversations->updateState(
            $conversation,
            $conversation->stateEnum(),
            $context->with(self::CONTEXT_KEY, $map),
        );
    }

    public function dismissRejected(string $externalUserId, int $requestId): void
    {
        $messageId = $this->takeMessageId($externalUserId, $requestId);

        if ($messageId === null) {
            return;
        }

        try {
            $this->telegram->deleteMessage($externalUserId, $messageId);
        } catch (\Throwable) {
        }
    }

    public function dismissResolved(string $externalUserId, int $requestId): void
    {
        $messageId = $this->takeMessageId($externalUserId, $requestId);

        if ($messageId === null) {
            return;
        }

        try {
            $this->telegram->editMessageText(
                $externalUserId,
                $messageId,
                '✅ این درخواست رسیدگی شد.',
            );
        } catch (\Throwable) {
            try {
                $this->telegram->deleteMessage($externalUserId, $messageId);
            } catch (\Throwable) {
            }
        }
    }

    private function takeMessageId(string $externalUserId, int $requestId): ?int
    {
        $conversation = $this->conversations->findByExternalUserId($externalUserId);

        if ($conversation === null) {
            return null;
        }

        $context = $conversation->contextDto();
        $map = $context->get(self::CONTEXT_KEY, []);

        if (! is_array($map)) {
            return null;
        }

        $messageId = (int) ($map[(string) $requestId] ?? 0);

        if ($messageId <= 0) {
            return null;
        }

        unset($map[(string) $requestId]);

        $this->conversations->updateState(
            $conversation,
            $conversation->stateEnum(),
            $context->with(self::CONTEXT_KEY, $map),
        );

        return $messageId;
    }

    /**
     * @param  array<string, mixed>  $sendResult
     */
    public static function extractMessageId(array $sendResult): int
    {
        return (int) ($sendResult['message_id'] ?? 0);
    }
}
