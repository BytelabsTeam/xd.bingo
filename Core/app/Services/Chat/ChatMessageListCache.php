<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

class ChatMessageListCache
{
    public function key(int $sessionId, int $userId): string
    {
        return "chat:messages:{$sessionId}:{$userId}:page1";
    }

    /**
     * @return array<string, mixed>|null
     */
    public function get(int $sessionId, int $userId): ?array
    {
        $value = $this->store()->get($this->key($sessionId, $userId));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(int $sessionId, int $userId, array $payload): void
    {
        $ttl = (int) config('nahsenas.chat_message_list_cache_ttl', 10);

        $this->store()->put($this->key($sessionId, $userId), $payload, $ttl);
    }

    public function forget(int $sessionId, int $userId): void
    {
        $this->store()->forget($this->key($sessionId, $userId));
    }

    public function invalidateForSessionParticipants(int $sessionId, int ...$userIds): void
    {
        foreach (array_unique($userIds) as $userId) {
            $this->forget($sessionId, $userId);
        }
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
