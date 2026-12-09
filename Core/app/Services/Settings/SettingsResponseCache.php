<?php

namespace App\Services\Settings;

use Illuminate\Support\Facades\Cache;

class SettingsResponseCache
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
        return "settings:{$userId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.settings_cache_ttl', 60);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
