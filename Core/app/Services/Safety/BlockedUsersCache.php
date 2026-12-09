<?php

namespace App\Services\Safety;

use Illuminate\Support\Facades\Cache;

class BlockedUsersCache
{
    /** @return list<int>|null */
    public function get(int $viewerId): ?array
    {
        $value = $this->store()->get($this->key($viewerId));

        if (! is_array($value)) {
            return null;
        }

        return array_values(array_map('intval', $value));
    }

    /** @param  list<int>  $blockedIds */
    public function put(int $viewerId, array $blockedIds): void
    {
        $this->store()->put($this->key($viewerId), $blockedIds, $this->ttlSeconds());
    }

    public function forget(int $viewerId): void
    {
        $this->store()->forget($this->key($viewerId));
    }

    private function key(int $viewerId): string
    {
        return "blocked_users:{$viewerId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.blocked_users_cache_ttl', 60);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
