<?php

namespace App\Services\BotProduct;

/**
 * Telegram chat ids allowed to see the in-bot product menu (preview).
 * Sourced from config('telegram.preview_chat_ids').
 */
class BotPreviewRegistry
{
    /** @var list<string> */
    private readonly array $previewChatIds;

    /**
     * @param  list<string>|null  $previewChatIds
     */
    public function __construct(?array $previewChatIds = null)
    {
        $ids = $previewChatIds ?? config('telegram.preview_chat_ids', []);

        $this->previewChatIds = array_values(array_unique(array_map(
            static fn (mixed $id): string => (string) $id,
            $ids,
        )));
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->previewChatIds;
    }

    public function isPreview(string $chatId): bool
    {
        return in_array($chatId, $this->previewChatIds, true);
    }

    public function hasPreviewUsers(): bool
    {
        return $this->previewChatIds !== [];
    }
}
