<?php

namespace App\Services\Miniapp;

use App\Models\User;
use App\Services\Profile\ProfileService;

/**
 * Keep miniapp bootstrap cache coherent without blocking hot request paths.
 */
class MiniappBootstrapCacheInvalidator
{
    public function forgetBootstrap(User|int $user): void
    {
        app(MiniappBootstrapResponseCache::class)->forget($this->userId($user));
    }

    public function patchLikes(User|int $user, int $count): void
    {
        $cache = app(MiniappBootstrapResponseCache::class);
        $userId = $this->userId($user);
        $cached = $cache->get($userId);
        if ($cached === null) {
            return;
        }

        $cached['likes'] = ['received_count' => $count];
        $cache->put($userId, $cached);
    }

    public function refreshBootstrap(User|int $user): void
    {
        $model = $user instanceof User
            ? $user
            : User::query()->find($user);

        if ($model === null) {
            if (is_int($user)) {
                app(MiniappBootstrapResponseCache::class)->forget($user);
            }

            return;
        }

        app(MiniappBootstrapService::class)->warmForUser($model);
    }

    public function refreshProfileAndBootstrap(User $user): void
    {
        app(ProfileService::class)->warmOwn($user);
        app(MiniappBootstrapService::class)->warmForUser($user);
    }

    public function warmProfileAndBootstrapAfterResponse(User $user): void
    {
        $userId = (int) $user->id;

        dispatch(function () use ($userId): void {
            $model = User::query()->find($userId);
            if ($model === null) {
                return;
            }

            app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($model);
        })->afterResponse();
    }

    private function userId(User|int $user): int
    {
        return $user instanceof User ? (int) $user->id : $user;
    }
}
