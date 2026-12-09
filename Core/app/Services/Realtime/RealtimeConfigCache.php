<?php

namespace App\Services\Realtime;

use Illuminate\Support\Facades\Cache;

class RealtimeConfigCache
{
    public const string STATIC_KEY_PREFIX = 'realtime:config:static:';

    public function staticKey(): string
    {
        $version = (string) config('nahsenas.integration_contract.version', '2.0.0');

        return self::STATIC_KEY_PREFIX.$version;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getStatic(): ?array
    {
        $value = Cache::get($this->staticKey());

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function putStatic(array $payload): void
    {
        Cache::forever($this->staticKey(), $payload);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getForUser(int $userId): ?array
    {
        $value = $this->store()->get($this->userKey($userId));

        return is_array($value) ? $value : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function putForUser(int $userId, array $payload): void
    {
        $this->store()->put($this->userKey($userId), $payload, $this->ttlSeconds());
    }

    public function forgetForUser(int $userId): void
    {
        $this->store()->forget($this->userKey($userId));
        app(\App\Services\Miniapp\MiniappBootstrapCacheInvalidator::class)->forgetBootstrap($userId);
    }

    private function userKey(int $userId): string
    {
        $version = (string) config('nahsenas.integration_contract.version', '2.0.0');

        return "realtime:config:{$version}:{$userId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.realtime_config_cache_ttl', 300);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
