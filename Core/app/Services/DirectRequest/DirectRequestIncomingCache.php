<?php

namespace App\Services\DirectRequest;

use Illuminate\Support\Facades\Cache;

class DirectRequestIncomingCache
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId): ?array
    {
        $value = $this->store()->get($this->key($userId));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(int $userId, array $payload): void
    {
        $this->store()->put($this->key($userId), $payload, $this->ttlSeconds());
    }

    public function forget(int $userId): void
    {
        $this->store()->forget($this->key($userId));
    }

    private function key(int $userId): string
    {
        return "chat_requests:incoming:{$userId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.incoming_requests_cache_ttl', 30);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
