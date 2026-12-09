<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Cache;

class MemberAuthUserCache
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(int $userId): ?array
    {
        $value = $this->store()->get($this->key($userId));

        return is_array($value) ? $value : null;
    }

    public function put(User $user): void
    {
        $this->store()->put($this->key((int) $user->id), $user->getAttributes(), $this->ttlSeconds());
    }

    public function forget(int $userId): void
    {
        $this->store()->forget($this->key($userId));
    }

    public function hydrate(int $userId): ?User
    {
        $attributes = $this->get($userId);

        if ($attributes === null) {
            return null;
        }

        $user = new User;
        $user->forceFill($attributes);
        $user->exists = true;

        return $user;
    }

    private function key(int $userId): string
    {
        return "auth:member:user:{$userId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.member_auth_user_cache_ttl', 60);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
