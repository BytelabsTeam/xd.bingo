<?php

namespace App\Contracts\Safety;

use App\Models\User;

interface BlockCheckerInterface
{
    public function assertNotBlocked(User $a, User $b): void;

    /** @return list<int> */
    public function blockedUserIdsFor(User $viewer): array;

    /** @return list<int> */
    public function usersWithPendingDirectRequestTo(User $viewer): array;
}
