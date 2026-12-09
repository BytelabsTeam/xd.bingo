<?php

namespace App\Services\Chat;

use App\Enums\ChatSessionStatus;
use App\Models\ChatSession;
use App\Models\User;

class ActiveDirectChatPartnerResolver
{
    /** @return list<int> */
    public function partnerIdsFor(User $viewer): array
    {
        return ChatSession::query()
            ->directChat()
            ->where('status', ChatSessionStatus::Active)
            ->where(function ($query) use ($viewer): void {
                $query->where('member_one_id', $viewer->id)
                    ->orWhere('member_two_id', $viewer->id);
            })
            ->get(['member_one_id', 'member_two_id'])
            ->map(function (ChatSession $session) use ($viewer): ?int {
                if ($session->member_one_id === $viewer->id) {
                    return $session->member_two_id;
                }

                if ($session->member_two_id === $viewer->id) {
                    return $session->member_one_id;
                }

                return null;
            })
            ->filter(static fn (?int $id): bool => $id !== null && $id !== $viewer->id)
            ->unique()
            ->values()
            ->all();
    }

    public function hasActiveChatWith(User $viewer, int $candidateId): bool
    {
        return in_array($candidateId, $this->partnerIdsFor($viewer), true);
    }
}
