<?php

namespace App\Services\Account;

use Illuminate\Support\Facades\Cache;
use App\Support\ReadModelPayloadNormalizer;

class AccountMeResponseCache
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId): ?array
    {
        $value = $this->store()->get($this->key($userId));

        if (! is_array($value)) {
            return null;
        }

        return ReadModelPayloadNormalizer::toPlainArray($value);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function put(int $userId, array $payload): void
    {
        $this->store()->put(
            $this->key($userId),
            ReadModelPayloadNormalizer::toPlainArray($payload),
            $this->ttlSeconds(),
        );
    }

    public function forget(int $userId): void
    {
        $this->store()->forget($this->key($userId));
    }

    private function key(int $userId): string
    {
        return "account:me:{$userId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.account_me_cache_ttl', 30);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
