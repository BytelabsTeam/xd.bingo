<?php

namespace App\Services\ChatReply;

use App\Contracts\ChatReply\ChatReplyPendingStoreInterface;
use App\DTO\ChatReply\PendingChatReply;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

class CacheChatReplyPendingStore implements ChatReplyPendingStoreInterface
{
    /** How long the user has to compose a quick-reply before the prompt expires. */
    private const PENDING_TTL = 1800; // 30 minutes

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    public function put(string $externalUserId, PendingChatReply $pending): void
    {
        $this->cache->put($this->key($externalUserId), $pending->toArray(), self::PENDING_TTL);
    }

    public function get(string $externalUserId): ?PendingChatReply
    {
        $data = $this->cache->get($this->key($externalUserId));

        return is_array($data) ? PendingChatReply::fromArray($data) : null;
    }

    public function clear(string $externalUserId): void
    {
        $this->cache->forget($this->key($externalUserId));
    }

    private function key(string $externalUserId): string
    {
        return "chat_reply:pending:{$externalUserId}";
    }
}
