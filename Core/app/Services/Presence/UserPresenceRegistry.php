<?php

namespace App\Services\Presence;

use Illuminate\Support\Facades\Cache;

class UserPresenceRegistry
{
    public const TTL_SECONDS = 30;

    private const KEY_PREFIX = 'presence:user:';

    private const SOCKET_USER_PREFIX = 'presence:socket-user:';

    private const USER_SOCKETS_PREFIX = 'presence:user-sockets:';

    public function markOnline(int $userId): bool
    {
        $key = $this->key($userId);
        $wasOnline = Cache::has($key);
        Cache::put($key, now()->toIso8601String(), self::TTL_SECONDS);

        return ! $wasOnline;
    }

    public function touch(int $userId): bool
    {
        return $this->markOnline($userId);
    }

    public function bindSocket(int $userId, string $socketId): void
    {
        $sockets = Cache::get($this->userSocketsKey($userId), []);
        if (! is_array($sockets)) {
            $sockets = [];
        }

        $sockets[$socketId] = true;
        Cache::put($this->userSocketsKey($userId), $sockets, self::TTL_SECONDS);
        Cache::put($this->socketUserKey($socketId), $userId, self::TTL_SECONDS);
    }

    /**
     * Returns user id when the released socket was the user's last active connection.
     */
    public function releaseSocket(string $socketId): ?int
    {
        $userId = Cache::get($this->socketUserKey($socketId));

        if (is_string($userId) && ctype_digit($userId)) {
            $userId = (int) $userId;
        }

        if (! is_int($userId)) {
            return null;
        }

        Cache::forget($this->socketUserKey($socketId));

        $sockets = Cache::get($this->userSocketsKey($userId), []);
        if (! is_array($sockets)) {
            $sockets = [];
        }

        unset($sockets[$socketId]);

        if ($sockets === []) {
            Cache::forget($this->userSocketsKey($userId));

            return $userId;
        }

        Cache::put($this->userSocketsKey($userId), $sockets, self::TTL_SECONDS);

        return null;
    }

    public function markOffline(int $userId): bool
    {
        if (! $this->isOnline($userId)) {
            return false;
        }

        Cache::forget($this->key($userId));
        Cache::forget($this->userSocketsKey($userId));

        return true;
    }

    public function isOnline(int $userId): bool
    {
        return Cache::has($this->key($userId));
    }

    /**
     * @param  int[]  $userIds
     * @return array<int, bool>
     */
    public function areOnline(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $uniqueIds = array_values(array_unique($userIds));
        $keyByUserId = [];

        foreach ($uniqueIds as $userId) {
            $keyByUserId[$userId] = $this->key($userId);
        }

        $stored = Cache::many(array_values($keyByUserId));
        $online = [];

        foreach ($keyByUserId as $userId => $cacheKey) {
            $online[$userId] = array_key_exists($cacheKey, $stored) && $stored[$cacheKey] !== null;
        }

        return $online;
    }

    public function onlineExpiresAt(int $userId): ?string
    {
        $stored = Cache::get($this->key($userId));

        if (! is_string($stored) || $stored === '') {
            return null;
        }

        return \Illuminate\Support\Carbon::parse($stored)
            ->addSeconds(self::TTL_SECONDS)
            ->toIso8601String();
    }

    private function key(int $userId): string
    {
        return self::KEY_PREFIX.$userId;
    }

    private function socketUserKey(string $socketId): string
    {
        return self::SOCKET_USER_PREFIX.$socketId;
    }

    private function userSocketsKey(int $userId): string
    {
        return self::USER_SOCKETS_PREFIX.$userId;
    }
}
