<?php

namespace App\Services\Account;

use App\Http\Resources\AccountLoginResource;
use App\Models\User;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Presence\UserPresenceService;
use App\Support\MemberTokenAbility;

class IntegrationMemberTokenService
{
    public function __construct(
        private readonly UserPresenceService $presence,
    ) {}

    public function mint(User $user): AccountLoginResource
    {
        // MiniApp open: count as real activity even if WS heartbeat is delayed.
        $this->presence->touchLastActiveAt($user);

        $token = $user->createToken(MemberTokenAbility::FULL_API_NAME)->plainTextToken;

        app(MiniappBootstrapCacheInvalidator::class)->warmProfileAndBootstrapAfterResponse($user);

        return new AccountLoginResource([
            'user' => $user->fresh(['platforms']),
            'token' => $token,
        ]);
    }
}
