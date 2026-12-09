<?php

namespace App\Services\Chat;

use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class ChatSessionDeleteService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatMessageListCache $messageListCache,
        private readonly ChatInboxListCache $inboxListCache,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    /**
     * Soft-delete the viewer's inbox row (and optionally the partner's), clearing history
     * visibility at history_cleared_before_message_id. Session row is never hard-deleted.
     *
     * @return array{
     *     session_id: int,
     *     for_both: bool,
     *     deleted_by_user_id: int,
     *     deleted_at: string,
     *     history_cleared_before_message_id: int|null
     * }
     */
    public function delete(User $actor, ChatSession $session, bool $forBoth = false): array
    {
        $this->access->assertCanAccessSession($actor, $session);

        $cutoff = $this->resolveCutoff($session, $actor);
        $deletedAt = now();
        $affectedUserIds = [$actor->id];

        DB::transaction(function () use ($actor, $session, $forBoth, $cutoff, $deletedAt, &$affectedUserIds): void {
            $this->softDeleteInboxForUser($actor->id, $session->id, $cutoff, $deletedAt, required: true);

            if ($forBoth) {
                $partnerIds = array_values(array_filter(
                    $this->access->participantUserIds($session),
                    fn (int $id): bool => $id !== $actor->id,
                ));

                foreach ($partnerIds as $partnerId) {
                    $this->softDeleteInboxForUser($partnerId, $session->id, $cutoff, $deletedAt, required: false);
                    $affectedUserIds[] = $partnerId;
                }

                $session->forceFill([
                    'deleted_at' => $deletedAt,
                    'deleted_by' => $actor->id,
                ])->save();
            }
        });

        $affectedUserIds = array_values(array_unique($affectedUserIds));
        $this->messageListCache->invalidateForSessionParticipants($session->id, ...$affectedUserIds);
        $this->inboxListCache->invalidateForUsers(...$affectedUserIds);

        $payload = [
            'session_id' => $session->id,
            'for_both' => $forBoth,
            'deleted_by_user_id' => $actor->id,
            'deleted_at' => $deletedAt->toIso8601String(),
            'history_cleared_before_message_id' => $cutoff,
        ];

        foreach ($affectedUserIds as $userId) {
            $this->realtime->sessionDeleted($userId, $payload);
        }

        return $payload;
    }

    private function softDeleteInboxForUser(int $userId, int $sessionId, ?int $cutoff, $deletedAt, bool $required = true): bool
    {
        $row = MemberChatInbox::withTrashed()
            ->where('user_id', $userId)
            ->where('session_id', $sessionId)
            ->first();

        if ($row === null) {
            if ($required) {
                throw new BusinessRuleException(
                    'This conversation is not in your inbox.',
                    ApiErrorCode::ChatNoInboxEntry,
                );
            }

            return false;
        }

        $row->forceFill([
            'history_cleared_before_message_id' => $cutoff,
            'deleted_at' => $deletedAt,
            'unread_count' => 0,
        ])->save();

        return true;
    }

    private function resolveCutoff(ChatSession $session, User $actor): ?int
    {
        $maxId = ChatMessage::query()
            ->where('session_id', $session->id)
            ->max('id');

        if ($maxId !== null) {
            return (int) $maxId;
        }

        $inboxLast = MemberChatInbox::withTrashed()
            ->where('user_id', $actor->id)
            ->where('session_id', $session->id)
            ->value('last_message_id');

        return $inboxLast !== null ? (int) $inboxLast : null;
    }
}
