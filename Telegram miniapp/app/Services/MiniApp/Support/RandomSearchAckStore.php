<?php

namespace App\Services\MiniApp\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Persists the member's acknowledgement that they started a random search with an
 * incomplete profile, so the Mini App only nudges them once.
 */
class RandomSearchAckStore
{
    private const PREFIX = 'miniapp:random_search_incomplete_ack:';

    public function has(string $externalUserId): bool
    {
        return (bool) Cache::get(self::PREFIX.$externalUserId, false);
    }

    public function acknowledge(string $externalUserId): void
    {
        Cache::put(self::PREFIX.$externalUserId, true, now()->addYear());
    }
}
