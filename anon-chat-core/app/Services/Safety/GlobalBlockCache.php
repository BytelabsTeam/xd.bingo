<?php

namespace App\Services\Safety;

use Illuminate\Support\Facades\Cache;

class GlobalBlockCache
{
    public function get(int $userA, int $userB): ?bool
    {
        $value = $this->store()->get($this->pairKey($userA, $userB));

        if ($value === null) {
            return null;
        }

        return (bool) $value;
    }

    public function put(int $userA, int $userB, bool $blocked): void
    {
        $this->store()->put(
            $this->pairKey($userA, $userB),
            $blocked ? 1 : 0,
            $this->ttlSeconds(),
        );
    }

    public function forget(int $userA, int $userB): void
    {
        $this->store()->forget($this->pairKey($userA, $userB));
    }

    private function pairKey(int $userA, int $userB): string
    {
        [$min, $max] = $userA < $userB ? [$userA, $userB] : [$userB, $userA];

        return "block:global:{$min}:{$max}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.chat_send.block_pair_cache_ttl', 60);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
