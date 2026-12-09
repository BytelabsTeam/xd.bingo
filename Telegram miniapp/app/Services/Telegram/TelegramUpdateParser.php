<?php

namespace App\Services\Telegram;

use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\MediaKind;

class TelegramUpdateParser
{
    /** Media types not accepted for chat quick-reply (or any bot compose path). */
    private const UNSUPPORTED_MEDIA_KEYS = [
        'audio', 'video_note', 'sticker', 'animation', 'contact', 'location', 'venue', 'poll',
        'dice', 'game', 'invoice',
    ];

    /**
     * @param  array<string, mixed>  $update
     */
    public function parse(array $update): ?TelegramUpdateData
    {
        $updateId = (int) ($update['update_id'] ?? 0);

        if (isset($update['callback_query']) && is_array($update['callback_query'])) {
            return $this->parseCallbackQuery($updateId, $update['callback_query']);
        }

        if (isset($update['message']) && is_array($update['message'])) {
            return $this->parseMessage($updateId, $update['message']);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function parseMessage(int $updateId, array $message): ?TelegramUpdateData
    {
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : null;

        if ($chat === null || ($chat['type'] ?? '') !== 'private') {
            return null;
        }

        $from = is_array($message['from'] ?? null) ? $message['from'] : null;

        if ($from === null) {
            return null;
        }

        $text = isset($message['text']) ? (string) $message['text'] : null;
        $caption = isset($message['caption']) ? (string) $message['caption'] : null;
        [$photoFileId, $mediaFileId, $mediaKind] = $this->extractSupportedMedia($message);
        $startPayload = null;

        if ($text !== null && str_starts_with($text, '/start')) {
            $parts = explode(' ', $text, 2);
            $startPayload = isset($parts[1]) ? trim($parts[1]) : null;
        }

        $hasUnsupported = $mediaFileId === null && $this->hasUnsupportedMedia($message);
        $replyToMessage = is_array($message['reply_to_message'] ?? null) ? $message['reply_to_message'] : null;

        return new TelegramUpdateData(
            updateId: $updateId,
            type: 'message',
            externalUserId: (string) $from['id'],
            text: $text,
            callbackQueryId: null,
            callbackData: null,
            messageId: isset($message['message_id']) ? (int) $message['message_id'] : null,
            replyToMessageId: isset($replyToMessage['message_id']) ? (int) $replyToMessage['message_id'] : null,
            startPayload: $startPayload,
            hasUnsupportedMedia: $hasUnsupported,
            raw: $message,
            from: $from,
            chat: $chat,
            photoFileId: $photoFileId,
            caption: $caption,
            mediaFileId: $mediaFileId,
            mediaKind: $mediaKind,
        );
    }

    /**
     * @param  array<string, mixed>  $callback
     */
    protected function parseCallbackQuery(int $updateId, array $callback): ?TelegramUpdateData
    {
        $from = is_array($callback['from'] ?? null) ? $callback['from'] : null;

        if ($from === null) {
            return null;
        }

        $message = is_array($callback['message'] ?? null) ? $callback['message'] : null;
        $chat = is_array($message['chat'] ?? null) ? $message['chat'] : null;

        if ($chat !== null && ($chat['type'] ?? '') !== 'private') {
            return null;
        }

        return new TelegramUpdateData(
            updateId: $updateId,
            type: 'callback_query',
            externalUserId: (string) $from['id'],
            text: null,
            callbackQueryId: (string) ($callback['id'] ?? ''),
            callbackData: isset($callback['data']) ? (string) $callback['data'] : null,
            messageId: isset($message['message_id']) ? (int) $message['message_id'] : null,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: $callback,
            from: $from,
            chat: $chat,
        );
    }

    /**
     * @param  array<string, mixed>  $message
     * @return array{0: ?string, 1: ?string, 2: ?MediaKind}
     */
    protected function extractSupportedMedia(array $message): array
    {
        $photoFileId = $this->extractPhotoFileId($message);

        if ($photoFileId !== null) {
            return [$photoFileId, $photoFileId, MediaKind::Image];
        }

        if (isset($message['voice']) && is_array($message['voice'])) {
            $fileId = $message['voice']['file_id'] ?? null;
            if (is_string($fileId) && $fileId !== '') {
                return [null, $fileId, MediaKind::Voice];
            }
        }

        if (isset($message['video']) && is_array($message['video'])) {
            $fileId = $message['video']['file_id'] ?? null;
            if (is_string($fileId) && $fileId !== '') {
                return [null, $fileId, MediaKind::Video];
            }
        }

        if (isset($message['document']) && is_array($message['document'])) {
            $fileId = $message['document']['file_id'] ?? null;
            if (is_string($fileId) && $fileId !== '') {
                return [null, $fileId, MediaKind::Document];
            }
        }

        return [null, null, null];
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function extractPhotoFileId(array $message): ?string
    {
        $sizes = $message['photo'] ?? null;

        if (! is_array($sizes) || $sizes === []) {
            return null;
        }

        $largest = $sizes[array_key_last($sizes)];
        $fileId = is_array($largest) ? ($largest['file_id'] ?? null) : null;

        return is_string($fileId) && $fileId !== '' ? $fileId : null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    protected function hasUnsupportedMedia(array $message): bool
    {
        foreach (self::UNSUPPORTED_MEDIA_KEYS as $key) {
            if (isset($message[$key])) {
                return true;
            }
        }

        return false;
    }
}
