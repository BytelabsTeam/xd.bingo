<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Enums\MediaKind;
use App\Enums\MessageContentType;
use App\Models\TelegramConversation;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramFileDownloader;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class BotActiveChatFlow
{
    public function __construct(
        private readonly ConversationRepositoryInterface $conversations,
        private readonly ChatClientInterface $chat,
        private readonly TelegramMessengerInterface $telegram,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly TelegramFileDownloader $files,
    ) {}

    public function leave(TelegramConversation $conversation, string $externalUserId): void
    {
        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext,
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::leftChat(),
            $this->menuBuilder->buildPreviewMainMenu(),
        );
    }

    public function handleMessage(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $sessionId = (int) $conversation->contextDto()->get('chat_session_id', 0);

        if ($sessionId <= 0) {
            $this->leave($conversation, $update->externalUserId);

            return true;
        }

        $text = trim((string) ($update->text ?? ''));

        if ($text === BotMenuLabels::LEAVE_CHAT || $text === BotMenuLabels::BACK_MENU) {
            $this->leave($conversation, $update->externalUserId);

            return true;
        }

        if ($text !== '' && str_starts_with($text, '/')) {
            return false;
        }

        $hasMedia = ($update->mediaFileId ?? $update->photoFileId) !== null && $update->mediaKind !== null;
        $body = $text !== '' ? $text : trim((string) ($update->caption ?? ''));

        if ($update->hasUnsupportedMedia && ! $hasMedia) {
            $this->telegram->sendMessage(
                $update->externalUserId,
                'این نوع رسانه پشتیبانی نمی‌شود.',
            );

            return true;
        }

        if ($body === '' && ! $hasMedia) {
            return true;
        }

        try {
            if ($hasMedia) {
                $this->sendMedia($update, $sessionId, $body);
            } else {
                $this->chat->sendChatMessage($update->externalUserId, [
                    'session_id' => $sessionId,
                    'client_message_id' => (string) Str::uuid(),
                    'content_type' => MessageContentType::Text->value,
                    'body' => $body,
                ]);
            }
        } catch (\Throwable $e) {
            Log::warning('bot_product_chat_send_failed', [
                'external_user_id' => $update->externalUserId,
                'session_id' => $sessionId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $update->externalUserId,
                BotProductMessages::chatSendFailed(),
            );

            return true;
        }

        // Keep keyboard; silent ack to avoid noise (optional short tick).
        return true;
    }

    private function sendMedia(TelegramUpdateData $update, int $sessionId, string $caption): void
    {
        $mediaKind = $update->mediaKind;
        $fileId = $update->mediaFileId ?? $update->photoFileId;

        if ($mediaKind === null || $fileId === null) {
            throw new \RuntimeException('Missing media for bot chat send.');
        }

        $downloaded = $this->files->download($fileId, $this->fallbackFileName($mediaKind));

        if ($downloaded === null) {
            throw new \RuntimeException('Could not download Telegram media for bot chat.');
        }

        $uploaded = $this->chat->uploadChatMedia(
            $update->externalUserId,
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
            'session_id' => $sessionId,
            'client_message_id' => (string) Str::uuid(),
            'content_type' => MessageContentType::Media->value,
            'media_ref' => $mediaRef,
            'media_kind' => (string) ($uploaded['media_kind'] ?? $mediaKind->value),
        ];

        if ($caption !== '') {
            $payload['body'] = $caption;
        }

        $this->chat->sendChatMessage($update->externalUserId, $payload);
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
