<?php

namespace App\Services\ChatReply;

use App\Contracts\ChatReply\ChatReplyPendingStoreInterface;
use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\ChatReply\PendingChatReply;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\MediaKind;
use App\Enums\MessageContentType;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\TelegramFileDownloader;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Services\Webhook\Handlers\DeliverChatMessageHandler;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Quick-reply from a ChatMessageReceived bot notification: arm compose mode,
 * accept text/media, and POST to Core with reply_to_message_id (same path as Mini App).
 */
class ChatReplyService
{
    public function __construct(
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly ChatReplyPendingStoreInterface $store,
        private readonly ChatClientInterface $chat,
        private readonly TelegramFileDownloader $files,
    ) {}

    public function acknowledgeCallback(string $callbackQueryId): void
    {
        $this->telegram->answerCallbackQuery($callbackQueryId);
    }

    public function beginReply(string $externalUserId, int $sessionId, int $replyToMessageId): void
    {
        $this->store->put($externalUserId, new PendingChatReply($sessionId, $replyToMessageId));

        $this->telegram->sendMessage(
            $externalUserId,
            BotMessages::replyPrompt(),
            [
                'reply_markup' => $this->keyboard->replyKeyboard(
                    [[BotMessages::cancelReplyButton()]],
                    oneTime: true,
                ),
            ],
        );
    }

    /**
     * @return array{session_id: int, message_id: int}|null
     */
    public function parseReplyCallback(string $callbackData): ?array
    {
        $prefix = DeliverChatMessageHandler::REPLY_CALLBACK_PREFIX;

        if (! str_starts_with($callbackData, $prefix)) {
            return null;
        }

        $rest = substr($callbackData, strlen($prefix));
        $parts = explode(':', $rest, 2);

        if (count($parts) !== 2) {
            return null;
        }

        $sessionId = (int) $parts[0];
        $messageId = (int) $parts[1];

        if ($sessionId <= 0 || $messageId <= 0) {
            return null;
        }

        return ['session_id' => $sessionId, 'message_id' => $messageId];
    }

    public function cancel(TelegramUpdateData $update): void
    {
        $this->store->clear($update->externalUserId);

        $this->telegram->sendMessage(
            $update->externalUserId,
            BotMessages::replyCancelled(),
            ['reply_markup' => $this->keyboard->removeReplyKeyboard()],
        );
    }

    public function notifyUnsupportedMedia(TelegramUpdateData $update): void
    {
        $this->telegram->sendMessage(
            $update->externalUserId,
            BotMessages::replyUnsupportedMedia(),
        );
    }

    public function submit(TelegramUpdateData $update): void
    {
        $pending = $this->store->get($update->externalUserId);

        if ($pending === null) {
            return;
        }

        $body = trim((string) ($update->text ?? $update->caption ?? ''));
        $mediaKind = $update->mediaKind;
        $mediaFileId = $update->mediaFileId ?? $update->photoFileId;

        try {
            if ($mediaFileId !== null && $mediaKind !== null) {
                $this->sendMediaReply($update->externalUserId, $pending, $mediaFileId, $mediaKind, $body);
            } elseif ($body !== '') {
                $this->sendTextReply($update->externalUserId, $pending, $body);
            } else {
                return;
            }
        } catch (\Throwable $e) {
            Log::channel('chat')->warning('chat.reply.send_failed', [
                'session_id' => $pending->sessionId,
                'reply_to_message_id' => $pending->replyToMessageId,
                'error' => $e->getMessage(),
            ]);

            $this->telegram->sendMessage(
                $update->externalUserId,
                BotMessages::replySendFailed(),
                ['reply_markup' => $this->keyboard->removeReplyKeyboard()],
            );
            $this->store->clear($update->externalUserId);

            return;
        }

        $this->store->clear($update->externalUserId);

        $this->telegram->sendMessage(
            $update->externalUserId,
            BotMessages::replySent(),
            ['reply_markup' => $this->keyboard->removeReplyKeyboard()],
        );
    }

    private function sendTextReply(string $externalUserId, PendingChatReply $pending, string $body): void
    {
        $this->chat->sendChatMessage($externalUserId, [
            'session_id' => $pending->sessionId,
            'client_message_id' => (string) Str::uuid(),
            'content_type' => MessageContentType::Text->value,
            'body' => $body,
            'reply_to_message_id' => $pending->replyToMessageId,
        ]);
    }

    private function sendMediaReply(
        string $externalUserId,
        PendingChatReply $pending,
        string $fileId,
        MediaKind $mediaKind,
        string $caption,
    ): void {
        $downloaded = $this->files->download($fileId, $this->fallbackFileName($mediaKind));

        if ($downloaded === null) {
            throw new \RuntimeException('Could not download Telegram media for chat reply.');
        }

        $uploaded = $this->chat->uploadChatMedia(
            $externalUserId,
            $downloaded->contents,
            $downloaded->fileName,
            $downloaded->mimeType,
            $mediaKind->value,
        );

        $mediaRef = (string) ($uploaded['media_ref'] ?? '');

        if ($mediaRef === '') {
            throw new \RuntimeException('Core media upload did not return media_ref.');
        }

        $payload = [
            'session_id' => $pending->sessionId,
            'client_message_id' => (string) Str::uuid(),
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $mediaRef,
            'media_kind' => (string) ($uploaded['media_kind'] ?? $mediaKind->value),
            'reply_to_message_id' => $pending->replyToMessageId,
        ];

        if ($caption !== '') {
            $payload['body'] = $caption;
        }

        $this->chat->sendChatMessage($externalUserId, $payload);
    }

    private function fallbackFileName(MediaKind $kind): string
    {
        return match ($kind) {
            MediaKind::Image => 'photo.jpg',
            MediaKind::Voice => 'voice.ogg',
            MediaKind::Video => 'video.mp4',
            MediaKind::Document => 'file.bin',
        };
    }
}
