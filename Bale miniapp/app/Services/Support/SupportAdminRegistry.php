<?php

namespace App\Services\Support;

/**
 * The set of Telegram chat ids allowed to receive and answer support tickets,
 * sourced from config('telegram.support.admin_chat_ids').
 */
class SupportAdminRegistry
{
    /** @var list<string> */
    private readonly array $adminChatIds;

    /**
     * @param  list<string>|null  $adminChatIds
     */
    public function __construct(?array $adminChatIds = null)
    {
        $ids = $adminChatIds ?? config('telegram.support.admin_chat_ids', []);

        $this->adminChatIds = array_values(array_unique(array_map(
            static fn (mixed $id): string => (string) $id,
            $ids,
        )));
    }

    /** @return list<string> */
    public function all(): array
    {
        return $this->adminChatIds;
    }

    public function isAdmin(string $chatId): bool
    {
        return in_array($chatId, $this->adminChatIds, true);
    }

    public function hasAdmins(): bool
    {
        return $this->adminChatIds !== [];
    }
}
