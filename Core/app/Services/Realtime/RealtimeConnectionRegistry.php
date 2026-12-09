<?php

namespace App\Services\Realtime;

use Illuminate\Support\Facades\Cache;

class RealtimeConnectionRegistry
{
    private const TTL_SECONDS = 86400;

    public function bind(string $socketId, int $userId): void
    {
        Cache::put($this->key($socketId), $userId, self::TTL_SECONDS);
    }

    public function resolveUserId(string $socketId): ?int
    {
        $userId = Cache::get($this->key($socketId));

        if (is_int($userId)) {
            return $userId;
        }

        // Redis cache returns numeric user ids as strings.
        if (is_string($userId) && ctype_digit($userId)) {
            return (int) $userId;
        }

        return null;
    }

    private function key(string $socketId): string
    {
        return 'reverb:socket-user:'.$socketId;
    }
}
