<?php

namespace App\Services\Account;

use App\Services\Auth\MemberAuthUserCache;

class MemberReadModelCacheInvalidator
{
    public function __construct(
        private readonly AccountMeResponseCache $accountMe,
        private readonly MemberAuthUserCache $authUser,
    ) {}

    public function forgetForUser(int $userId): void
    {
        $this->accountMe->forget($userId);
        $this->authUser->forget($userId);
    }
}
