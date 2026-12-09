<?php

namespace App\Services\MiniApp\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Tracks which chat session a member is actively viewing in the Mini App so
 * bot push notifications can be suppressed for that thread.
 */
class ChatPresenceStore
{
    private const PREFIX = 'miniapp:chat_presence:';

    public function touch(string $externalUserId, int $sessionId): void
    {
        Cache::put(
            self::PREFIX.$externalUserId,
            $sessionId,
            now()->addSeconds($this->ttlSeconds()),
        );
    }

    public function clear(string $externalUserId): void
    {
        Cache::forget(self::PREFIX.$externalUserId);
    }

    public function isViewing(string $externalUserId, int $sessionId): bool
    {
        if ($sessionId <= 0) {
            return false;
        }

        $viewing = Cache::get(self::PREFIX.$externalUserId);

        return is_int($viewing) ? $viewing === $sessionId : (int) $viewing === $sessionId;
    }

    private function ttlSeconds(): int
    {
        return max(15, (int) config('miniapp.presence_ttl_seconds', 60));
    }
}
