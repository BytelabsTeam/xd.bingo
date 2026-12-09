<?php

namespace App\Services\Support;

/**
 * Maps Telegram admin chat ids to Core external user ids for support agents.
 *
 * @see config('telegram.support.agent_external_user_ids')
 */
class SupportAgentRegistry
{
    /**
     * @param  array<string, string>|null  $map
     */
    public function __construct(
        private readonly ?array $map = null,
    ) {}

    public function externalUserIdForAdmin(string $adminChatId): ?string
    {
        $map = $this->map ?? config('telegram.support.agent_external_user_ids', []);

        $value = $map[$adminChatId] ?? $map[(string) (int) $adminChatId] ?? null;

        return is_string($value) && $value !== '' ? $value : null;
    }
}
