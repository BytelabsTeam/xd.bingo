<?php

namespace App\Services\Chat;

final class MemberHasChatResolver
{
    public function __construct(
        private readonly NeverChattedMembersStore $neverChatted,
    ) {}

    /**
     * @param  list<int>  $userIds
     * @return array<int, bool>
     */
    public function forUserIds(array $userIds): array
    {
        return $this->neverChatted->forUserIds($userIds);
    }
}
