<?php

namespace App\Services\Auth;

use App\Models\User;
use Laravel\Sanctum\PersonalAccessToken;

class SanctumTokenResolver
{
    public function __construct(
        private readonly SanctumTokenCache $cache,
        private readonly MemberAuthUserCache $userCache,
    ) {}

    public function resolve(string $plainToken): ?User
    {
        $cached = $this->cache->get($plainToken);

        if ($cached !== null) {
            $user = $this->userCache->hydrate((int) $cached['tokenable_id']);

            if ($user === null) {
                $user = User::query()->find($cached['tokenable_id']);

                if ($user === null) {
                    $this->cache->forget($plainToken);

                    return null;
                }

                $this->userCache->put($user);
            }

            $accessToken = $this->hydrateToken($cached);
            $user->withAccessToken($accessToken);

            return $user;
        }

        $accessToken = PersonalAccessToken::findToken($plainToken);

        if ($accessToken === null) {
            return null;
        }

        $user = $accessToken->tokenable;

        if (! $user instanceof User) {
            return null;
        }

        $this->cache->put($plainToken, $accessToken);
        $this->userCache->put($user);
        $user->withAccessToken($accessToken);

        return $user;
    }

    /**
     * @param  array{id: int, tokenable_id: int, name: string, abilities: list<string>}  $cached
     */
    private function hydrateToken(array $cached): PersonalAccessToken
    {
        $token = new PersonalAccessToken;
        $token->forceFill([
            'id' => $cached['id'],
            'tokenable_id' => $cached['tokenable_id'],
            'name' => $cached['name'],
            'abilities' => $cached['abilities'],
        ]);
        $token->exists = true;

        return $token;
    }
}
