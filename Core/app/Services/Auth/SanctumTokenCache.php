<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\PersonalAccessToken;

class SanctumTokenCache
{
    /**
     * @return array{id: int, tokenable_id: int, name: string, abilities: list<string>}|null
     */
    public function get(string $plainToken): ?array
    {
        $value = $this->store()->get($this->key($plainToken));

        return is_array($value) ? $value : null;
    }

    public function put(string $plainToken, PersonalAccessToken $accessToken): void
    {
        $this->store()->put($this->key($plainToken), [
            'id' => (int) $accessToken->id,
            'tokenable_id' => (int) $accessToken->tokenable_id,
            'name' => (string) $accessToken->name,
            'abilities' => $accessToken->abilities ?? ['*'],
        ], $this->ttlSeconds());
    }

    public function forget(string $plainToken): void
    {
        $this->store()->forget($this->key($plainToken));
    }

    private function key(string $plainToken): string
    {
        return 'auth:sanctum:'.hash('sha256', $plainToken);
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.sanctum_token_cache_ttl', 60);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
