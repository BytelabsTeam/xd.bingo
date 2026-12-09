<?php

namespace App\Services\Chat;

use App\Enums\ChatSessionStatus;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

final class ViewerDirectChatSessionResolver
{
    /**
     * Map partner user id → DirectChat session id (Active or Ended) for the viewer.
     *
     * Prefers Active over Ended when both exist for the same pair.
     *
     * @param  list<int>  $partnerIds
     * @return array<int, int>
     */
    public function sessionIdsForPartners(User $viewer, array $partnerIds): array
    {
        $partnerIds = array_values(array_unique(array_map('intval', $partnerIds)));
        $partnerIds = array_values(array_filter(
            $partnerIds,
            fn (int $id): bool => $id > 0 && $id !== (int) $viewer->id,
        ));

        if ($partnerIds === []) {
            return [];
        }

        $viewerId = (int) $viewer->id;
        $statuses = [
            ChatSessionStatus::Active->value,
            ChatSessionStatus::Ended->value,
        ];

        $sessions = ChatSession::query()
            ->directChat()
            ->whereIn('status', $statuses)
            ->where(function (Builder $query) use ($viewerId, $partnerIds): void {
                $query->where(function (Builder $inner) use ($viewerId, $partnerIds): void {
                    $inner->where('member_one_id', $viewerId)
                        ->whereIn('member_two_id', $partnerIds);
                })->orWhere(function (Builder $inner) use ($viewerId, $partnerIds): void {
                    $inner->where('member_two_id', $viewerId)
                        ->whereIn('member_one_id', $partnerIds);
                });
            })
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [ChatSessionStatus::Active->value])
            ->orderByDesc('id')
            ->get(['id', 'member_one_id', 'member_two_id']);

        $result = [];

        foreach ($sessions as $session) {
            $partnerId = (int) $session->member_one_id === $viewerId
                ? (int) $session->member_two_id
                : (int) $session->member_one_id;

            if (! in_array($partnerId, $partnerIds, true) || isset($result[$partnerId])) {
                continue;
            }

            $result[$partnerId] = (int) $session->id;
        }

        return $result;
    }

    public function sessionIdWith(User $viewer, int $partnerId): ?int
    {
        $map = $this->sessionIdsForPartners($viewer, [$partnerId]);

        return $map[$partnerId] ?? null;
    }
}
