<?php

namespace Tests\Concerns;

use App\Enums\Platform;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Support\Facades\Log;

trait MemberPlatformTestHelpers
{
    /** @return array<string, string> */
    protected function sanctumHeaders(string $token, ?string $xPlatform = null): array
    {
        $headers = [
            'Authorization' => 'Bearer '.$token,
            'Accept' => 'application/json',
        ];

        if ($xPlatform !== null) {
            $headers['X-Platform'] = $xPlatform;
        }

        return $headers;
    }

    protected function createLinkedUser(
        Platform $platform,
        string $externalUserId,
        ?Platform $activePlatform = null,
    ): User {
        $user = User::factory()->create([
            'active_platform' => $activePlatform ?? $platform,
        ]);

        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => $platform,
            'external_user_id' => $externalUserId,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user;
    }

    protected function linkPlatform(User $user, Platform $platform, string $externalUserId): void
    {
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => $platform,
            'external_user_id' => $externalUserId,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);
    }

    protected function assertClientPlatformWasLogged(string $platform): void
    {
        Log::shouldHaveReceived('shareContext')->with(['client_platform' => $platform]);
        $this->addToAssertionCount(1);
    }
}
