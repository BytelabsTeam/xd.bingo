<?php

namespace App\Services\Account;

use App\Enums\Platform;
use App\Models\UserPlatform;
use Illuminate\Support\Facades\Cache;

class UserPlatformLinkageCache
{
    /** @return list<string> */
    public function linkedPlatformValues(int $userId): array
    {
        $cached = $this->store()->get($this->key($userId));

        if (is_array($cached)) {
            return array_values(array_map('strval', $cached));
        }

        $values = UserPlatform::query()
            ->where('user_id', $userId)
            ->pluck('platform')
            ->map(fn (Platform $platform): string => $platform->value)
            ->values()
            ->all();

        $this->store()->put($this->key($userId), $values, $this->ttlSeconds());

        return $values;
    }

    public function isLinked(int $userId, Platform $platform): bool
    {
        if ($platform === Platform::Web) {
            return true;
        }

        return in_array($platform->value, $this->linkedPlatformValues($userId), true);
    }

    public function forget(int $userId): void
    {
        $this->store()->forget($this->key($userId));
    }

    private function key(int $userId): string
    {
        return "user:{$userId}:platforms";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.user_platform_linkage_cache_ttl', 300);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
