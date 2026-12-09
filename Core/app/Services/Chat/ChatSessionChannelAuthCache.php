<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

class ChatSessionChannelAuthCache
{
    public function key(int $sessionId, int $userId): string
    {
        return "chat:session_channel_auth:{$sessionId}:{$userId}";
    }

    public function get(int $sessionId, int $userId): ?bool
    {
        $value = $this->store()->get($this->key($sessionId, $userId));

        return is_bool($value) ? $value : null;
    }

    public function put(int $sessionId, int $userId, bool $allowed): void
    {
        $ttl = (int) config('nahsenas.session_channel_auth_cache_ttl', 60);

        $this->store()->put($this->key($sessionId, $userId), $allowed, $ttl);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
