<?php

namespace App\Services\Matching;

use Illuminate\Support\Facades\Cache;

class RandomMatchStatusCache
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
        return "random_match:status:{$userId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.random_match_status_cache_ttl', 10);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
