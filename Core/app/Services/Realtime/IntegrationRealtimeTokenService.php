<?php

namespace App\Services\Realtime;

use App\Models\User;
use App\Support\MemberTokenAbility;

class IntegrationRealtimeTokenService
{
    public function __construct(
        private readonly RealtimeConfigBuilder $configBuilder,
    ) {}

    /**
     * @return array{token: string, expires_at: null, realtime: array<string, mixed>}
     */
    public function mint(User $user): array
    {
        $user->tokens()->where('name', MemberTokenAbility::BRIDGE_NAME)->delete();

        $accessToken = $user->createToken(
            MemberTokenAbility::BRIDGE_NAME,
            [MemberTokenAbility::REALTIME_CONNECT],
        );

        return [
            'token' => $accessToken->plainTextToken,
            'expires_at' => null,
            'realtime' => $this->configBuilder->forUser($user),
        ];
    }
}
