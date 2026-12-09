<?php

namespace App\Services\Chat;

use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Carbon;

class ChatMessageDeleteService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatClientMessageIdempotencyStore $idempotency,
        private readonly ChatDeletedClientMessageTombstoneStore $tombstones,
        private readonly ChatPendingEditStore $pendingEdits,
        private readonly ChatDeletedMessagesLogStore $deletedLog,
        private readonly ChatInboxService $inbox,
        private readonly ChatMessageListCache $messageListCache,
        private readonly ChatInboxListCache $inboxListCache,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    /**
     * @return array{session_id: int, message_id: int|null, client_message_id: string|null, deleted_by_user_id: int, deleted_at: string}
     */
    public function deleteByMessageId(User $actor, ChatMessage $message, ?string $clientMessageId = null): array
    {
        $session = ChatSession::query()->findOrFail($message->session_id);
        $this->access->assertCanAccessSession($actor, $session);
        $this->assertCanDelete($actor, $message);

        return $this->performDelete($actor, $session, $message, $clientMessageId);
    }

    /**
     * @return array{session_id: int, message_id: int|null, client_message_id: string|null, deleted_by_user_id: int, deleted_at: string}
     */
    public function deleteByClientMessageId(User $actor, ChatSession $session, string $clientMessageId): array
    {
        $this->access->assertCanAccessSession($actor, $session);

        if ($clientMessageId === '') {
            throw new BusinessRuleException(
                'Message not found.',
                ApiErrorCode::ChatMessageNotFound,
            );
        }

        $messageId = $this->idempotency->getMessageId($session->id, $clientMessageId);
        $message = null;

        if ($messageId !== null) {
            $message = ChatMessage::withTrashed()->find($messageId);
            if ($message !== null && $message->session_id !== $session->id) {
                $message = null;
            }
        }

        if ($message !== null) {
            $this->assertCanDelete($actor, $message);

            return $this->performDelete($actor, $session, $message, $clientMessageId);
        }

        if ($this->tombstones->has($session->id, $clientMessageId)) {
            return [
                'session_id' => $session->id,
                'message_id' => null,
                'client_message_id' => $clientMessageId,
                'deleted_by_user_id' => $actor->id,
                'deleted_at' => now()->toIso8601String(),
            ];
        }

        $this->assertCanDeleteUnpersisted($actor, $session, $clientMessageId);

        return $this->performDelete($actor, $session, null, $clientMessageId);
    }

    /**
     * @return array{deletions: list<array{message_id: int|null, client_message_id: string|null, deleted_at_ms: int}>, next_since: int, since: int}
     */
    public function fetchDeletedSince(User $user, ChatSession $session, int $sinceMs): array
    {
        $this->access->assertCanAccessSession($user, $session);

        $sinceMs = max(0, $sinceMs);
        $result = $this->deletedLog->fetchSince($session->id, $user->id, $sinceMs);

        return [
            'since' => $sinceMs,
            'deletions' => $result['deletions'],
            'next_since' => $result['next_since'],
        ];
    }

    private function assertCanDelete(User $actor, ChatMessage $message): void
    {
        if ($message->content_type === MessageContentType::System) {
            throw new BusinessRuleException(
                'You cannot delete system messages.',
                ApiErrorCode::ChatCannotDeleteSystem,
            );
        }

        if ($message->sender_id !== $actor->id) {
            throw new BusinessRuleException(
                'You can only delete your own messages.',
                ApiErrorCode::ChatCannotDeleteOthers,
            );
        }
    }

    private function assertCanDeleteUnpersisted(User $actor, ChatSession $session, string $clientMessageId): void
    {
        if ($this->tombstones->has($session->id, $clientMessageId)) {
            return;
        }

        $pendingSenderId = $this->idempotency->getPendingSenderId($session->id, $clientMessageId);

        if ($pendingSenderId !== null) {
            if ($pendingSenderId !== $actor->id) {
                throw new BusinessRuleException(
                    'You can only delete your own messages.',
                    ApiErrorCode::ChatCannotDeleteOthers,
                );
            }

            return;
        }

        // Not yet accepted / unknown — only allow the actor to tombstone their own outbound id
        // if they are a participant (sender owns client_message_id before accept).
        if (! $this->access->userCanAccessSession($actor, $session)) {
            throw new BusinessRuleException(
                'You are not part of this conversation.',
                ApiErrorCode::ChatNotParticipant,
            );
        }

        // Pre-accept delete: treat as sender-owned tombstone (client generated the UUID).
        // Partners cannot know another user's client_message_id without interception.
    }

    /**
     * @return array{session_id: int, message_id: int|null, client_message_id: string|null, deleted_by_user_id: int, deleted_at: string}
     */
    private function performDelete(
        User $actor,
        ChatSession $session,
        ?ChatMessage $message,
        ?string $clientMessageId,
    ): array {
        if ($message === null && ($clientMessageId === null || $clientMessageId === '')) {
            throw new BusinessRuleException(
                'Message not found.',
                ApiErrorCode::ChatMessageNotFound,
            );
        }

        if ($message !== null && $message->trashed()) {
            return $this->alreadyDeletedPayload($actor, $session, $message, $clientMessageId);
        }

        if ($clientMessageId !== null && $clientMessageId !== '') {
            $this->tombstones->put($session->id, $clientMessageId);
            $this->pendingEdits->forget($session->id, $clientMessageId);
        }

        $messageId = $message?->id;

        if ($message !== null) {
            $wasLast = MemberChatInbox::query()
                ->where('session_id', $session->id)
                ->where('last_message_id', $message->id)
                ->exists();

            $message->delete();

            if ($wasLast) {
                $previous = ChatMessage::query()
                    ->where('session_id', $session->id)
                    ->orderByDesc('id')
                    ->first();

                $this->inbox->resyncLastMessage($session, $previous);
            }

            $participantIds = $this->access->participantUserIds($session);
            $this->messageListCache->invalidateForSessionParticipants($session->id, ...$participantIds);
            $this->inboxListCache->invalidateForUsers(...$participantIds);
        }

        $deletedAtMs = $this->deletedLog->append(
            $session->id,
            $this->access->participantUserIds($session),
            $messageId,
            $clientMessageId !== null && $clientMessageId !== '' ? $clientMessageId : null,
        );

        $payload = [
            'session_id' => $session->id,
            'message_id' => $messageId,
            'client_message_id' => $clientMessageId !== null && $clientMessageId !== '' ? $clientMessageId : null,
            'deleted_by_user_id' => $actor->id,
            'deleted_at' => Carbon::createFromTimestampMs($deletedAtMs)->toIso8601String(),
        ];

        $this->realtime->messageDeleted($session->id, $payload);

        return $payload;
    }

    /**
     * @return array{session_id: int, message_id: int|null, client_message_id: string|null, deleted_by_user_id: int, deleted_at: string}
     */
    private function alreadyDeletedPayload(
        User $actor,
        ChatSession $session,
        ChatMessage $message,
        ?string $clientMessageId,
    ): array {
        if ($clientMessageId !== null && $clientMessageId !== '') {
            $this->tombstones->put($session->id, $clientMessageId);
        }

        return [
            'session_id' => $session->id,
            'message_id' => $message->id,
            'client_message_id' => $clientMessageId !== null && $clientMessageId !== '' ? $clientMessageId : null,
            'deleted_by_user_id' => $actor->id,
            'deleted_at' => $message->deleted_at?->toIso8601String() ?? now()->toIso8601String(),
        ];
    }
}
