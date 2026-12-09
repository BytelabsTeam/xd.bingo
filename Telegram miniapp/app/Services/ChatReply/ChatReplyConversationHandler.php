<?php

namespace App\Services\ChatReply;

use App\Contracts\ChatReply\ChatReplyPendingStoreInterface;
use App\DTO\Telegram\TelegramUpdateData;
use App\Services\Telegram\BotMessages;
use App\Services\Webhook\Handlers\DeliverChatMessageHandler;

/**
 * Routes inbound updates for bot quick-reply compose mode.
 * Returns true when the update is consumed.
 *
 * Slash commands clear pending state and return false so GlobalCommandHandler
 * (e.g. /start) still runs.
 */
class ChatReplyConversationHandler
{
    public function __construct(
        private readonly ChatReplyService $service,
        private readonly ChatReplyPendingStoreInterface $store,
    ) {}

    public function handle(TelegramUpdateData $update): bool
    {
        if ($update->callbackData !== null) {
            return $this->handleCallback($update);
        }

        if ($update->type !== 'message') {
            return false;
        }

        if ($this->store->get($update->externalUserId) === null) {
            return false;
        }

        return $this->handlePendingMessage($update);
    }

    private function handleCallback(TelegramUpdateData $update): bool
    {
        $data = (string) $update->callbackData;

        if (! str_starts_with($data, DeliverChatMessageHandler::REPLY_CALLBACK_PREFIX)) {
            return false;
        }

        $parsed = $this->service->parseReplyCallback($data);

        if ($update->callbackQueryId !== null) {
            $this->service->acknowledgeCallback($update->callbackQueryId);
        }

        if ($parsed === null) {
            return true;
        }

        $this->service->beginReply(
            $update->externalUserId,
            $parsed['session_id'],
            $parsed['message_id'],
        );

        return true;
    }

    private function handlePendingMessage(TelegramUpdateData $update): bool
    {
        $text = trim((string) ($update->text ?? ''));

        if ($text !== '' && str_starts_with($text, '/')) {
            $this->store->clear($update->externalUserId);

            return false;
        }

        if ($text === BotMessages::cancelReplyButton()) {
            $this->service->cancel($update);

            return true;
        }

        $hasMedia = ($update->mediaFileId ?? $update->photoFileId) !== null && $update->mediaKind !== null;
        $body = $text !== '' ? $text : trim((string) ($update->caption ?? ''));

        if ($update->hasUnsupportedMedia && ! $hasMedia) {
            $this->service->notifyUnsupportedMedia($update);

            return true;
        }

        if ($body === '' && ! $hasMedia) {
            return true;
        }

        $this->service->submit($update);

        return true;
    }
}
