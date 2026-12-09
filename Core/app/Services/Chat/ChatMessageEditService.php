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

class ChatMessageEditService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly ChatClientMessageIdempotencyStore $idempotency,
        private readonly ChatDeletedClientMessageTombstoneStore $tombstones,
        private readonly ChatPendingEditStore $pendingEdits,
        private readonly ChatEditedMessagesLogStore $editedLog,
        private readonly ChatInboxService $inbox,
        private readonly ChatMessageListCache $messageListCache,
        private readonly ChatInboxListCache $inboxListCache,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    public function editByMessageId(User $actor, ChatMessage $message, string $body, ?string $clientMessageId = null): ChatMessage
    {
        $session = ChatSession::query()->findOrFail($message->session_id);
        $this->access->assertCanAccessSession($actor, $session);
        $normalized = $this->normalizeBody($body);
        $this->assertCanEdit($actor, $message);
        $this->assertWithinEditWindow($message);

        return $this->performEdit($actor, $session, $message, $normalized, $clientMessageId);
    }

    /**
     * @return ChatMessage|array{session_id: int, client_message_id: string, body: string, edited_at: string, status: 'pending'}
     */
    public function editByClientMessageId(User $actor, ChatSession $session, string $clientMessageId, string $body): ChatMessage|array
    {
        $this->access->assertCanAccessSession($actor, $session);
        $normalized = $this->normalizeBody($body);

        if ($clientMessageId === '') {
            throw new BusinessRuleException(
                'Message not found.',
                ApiErrorCode::ChatMessageNotFound,
            );
        }

        if ($this->tombstones->has($session->id, $clientMessageId)) {
            throw new BusinessRuleException(
                'Message not found.',
                ApiErrorCode::ChatMessageNotFound,
            );
        }

        $messageId = $this->idempotency->getMessageId($session->id, $clientMessageId);
        $message = null;

        if ($messageId !== null) {
            $message = ChatMessage::query()->find($messageId);
            if ($message !== null && $message->session_id !== $session->id) {
                $message = null;
            }
        }

        if ($message !== null) {
            $this->assertCanEdit($actor, $message);
            $this->assertWithinEditWindow($message);

            return $this->performEdit($actor, $session, $message, $normalized, $clientMessageId);
        }

        $this->assertCanEditUnpersisted($actor, $session, $clientMessageId);
        $this->pendingEdits->put($session->id, $clientMessageId, $normalized, $actor->id);

        return [
            'session_id' => $session->id,
            'client_message_id' => $clientMessageId,
            'body' => $normalized,
            'edited_at' => now()->toIso8601String(),
            'status' => 'pending',
        ];
    }

    /**
     * @return array{edits: list<array{message_id: int|null, client_message_id: string|null, body: string, edited_at_ms: int}>, next_since: int, since: int}
     */
    public function fetchEditedSince(User $user, ChatSession $session, int $sinceMs): array
    {
        $this->access->assertCanAccessSession($user, $session);

        $sinceMs = max(0, $sinceMs);
        $result = $this->editedLog->fetchSince($session->id, $user->id, $sinceMs);

        return [
            'since' => $sinceMs,
            'edits' => $result['edits'],
            'next_since' => $result['next_since'],
        ];
    }

    /**
     * Apply a queued pre-persist edit after the row exists. Returns true if body was changed.
     */
    public function applyPendingEditAfterPersist(
        ChatSession $session,
        ChatMessage $message,
        string $clientMessageId,
    ): bool {
        $pending = $this->pendingEdits->get($session->id, $clientMessageId);
        $this->pendingEdits->forget($session->id, $clientMessageId);

        if ($pending === null) {
            return false;
        }

        if ($this->tombstones->has($session->id, $clientMessageId)) {
            return false;
        }

        $body = trim($pending['body']);
        if ($body === '') {
            return false;
        }

        if (! $this->isWithinEditWindow($message)) {
            return false;
        }

        if ((string) $message->body === $body) {
            return false;
        }

        $editedAt = now();
        $message->body = $body;
        $message->edited_at = $editedAt;
        $message->save();

        $this->editedLog->append(
            $session->id,
            $this->access->participantUserIds($session),
            $message->id,
            $clientMessageId,
            $body,
            (int) floor(microtime(true) * 1000),
        );

        if ($this->isLastMessageInSession($session, $message)) {
            $this->inbox->resyncLastMessage($session, $message);
        }

        $participantIds = $this->access->participantUserIds($session);
        $this->messageListCache->invalidateForSessionParticipants($session->id, ...$participantIds);
        $this->inboxListCache->invalidateForUsers(...$participantIds);

        $this->broadcastUpdatedToParticipants($session, $message);

        return true;
    }

    public function discardPendingEdit(int $sessionId, string $clientMessageId): void
    {
        $this->pendingEdits->forget($sessionId, $clientMessageId);
    }

    private function performEdit(
        User $actor,
        ChatSession $session,
        ChatMessage $message,
        string $body,
        ?string $clientMessageId,
    ): ChatMessage {
        if ((string) $message->body === $body) {
            return $message->loadMissing(['replyTo', 'reactions']);
        }

        $editedAt = now();
        $message->body = $body;
        $message->edited_at = $editedAt;
        $message->save();

        $this->editedLog->append(
            $session->id,
            $this->access->participantUserIds($session),
            $message->id,
            $clientMessageId !== null && $clientMessageId !== '' ? $clientMessageId : null,
            $body,
            (int) floor(microtime(true) * 1000),
        );

        if ($this->isLastMessageInSession($session, $message)) {
            $this->inbox->resyncLastMessage($session, $message);
        }

        $participantIds = $this->access->participantUserIds($session);
        $this->messageListCache->invalidateForSessionParticipants($session->id, ...$participantIds);
        $this->inboxListCache->invalidateForUsers(...$participantIds);

        $message->loadMissing(['replyTo', 'reactions', 'session.memberOne', 'session.memberTwo']);
        $this->broadcastUpdatedToParticipants($session, $message);

        return $message;
    }

    /**
     * True when no newer (higher id) non-deleted message exists in the session.
     * Prefer this over trusting denormalized inbox.last_message_id, which can lag persist.
     */
    private function isLastMessageInSession(ChatSession $session, ChatMessage $message): bool
    {
        return ! ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('id', '>', $message->id)
            ->exists();
    }

    private function broadcastUpdatedToParticipants(ChatSession $session, ChatMessage $message): void
    {
        foreach ($this->access->participantUserIds($session) as $userId) {
            $viewer = User::query()->find($userId);
            if (! $viewer) {
                continue;
            }

            $inbox = MemberChatInbox::query()
                ->where('user_id', $viewer->id)
                ->where('session_id', $session->id)
                ->first();

            $this->realtime->messageUpdated($message, $viewer, $inbox);
        }
    }

    private function normalizeBody(string $body): string
    {
        $normalized = trim($body);
        if ($normalized === '') {
            throw new BusinessRuleException(
                'Message body is required.',
                ApiErrorCode::ChatEditBodyRequired,
            );
        }

        if (mb_strlen($normalized) > 5000) {
            throw new BusinessRuleException(
                'Message body is too long.',
                ApiErrorCode::ChatEditBodyRequired,
            );
        }

        return $normalized;
    }

    private function assertCanEdit(User $actor, ChatMessage $message): void
    {
        if ($message->content_type === MessageContentType::System) {
            throw new BusinessRuleException(
                'You cannot edit system messages.',
                ApiErrorCode::ChatCannotEditSystem,
            );
        }

        if (
            $message->content_type !== MessageContentType::Text
            && $message->content_type !== MessageContentType::Media
        ) {
            throw new BusinessRuleException(
                'Only text messages and media captions can be edited.',
                ApiErrorCode::ChatCannotEditContentType,
            );
        }

        if ($message->sender_id !== $actor->id) {
            throw new BusinessRuleException(
                'You can only edit your own messages.',
                ApiErrorCode::ChatCannotEditOthers,
            );
        }
    }

    private function assertCanEditUnpersisted(User $actor, ChatSession $session, string $clientMessageId): void
    {
        $pendingSenderId = $this->idempotency->getPendingSenderId($session->id, $clientMessageId);

        if ($pendingSenderId !== null) {
            if ($pendingSenderId !== $actor->id) {
                throw new BusinessRuleException(
                    'You can only edit your own messages.',
                    ApiErrorCode::ChatCannotEditOthers,
                );
            }

            return;
        }

        if (! $this->access->userCanAccessSession($actor, $session)) {
            throw new BusinessRuleException(
                'You are not part of this conversation.',
                ApiErrorCode::ChatNotParticipant,
            );
        }
    }

    private function assertWithinEditWindow(ChatMessage $message): void
    {
        if (! $this->isWithinEditWindow($message)) {
            throw new BusinessRuleException(
                'The edit window for this message has expired.',
                ApiErrorCode::ChatEditWindowExpired,
            );
        }
    }

    private function isWithinEditWindow(ChatMessage $message): bool
    {
        $windowSeconds = (int) config('nahsenas.chat_send.edit_window_seconds', 172800);
        if ($windowSeconds <= 0) {
            return true;
        }

        $createdAt = $message->created_at;
        if ($createdAt === null) {
            return true;
        }

        return $createdAt->greaterThanOrEqualTo(Carbon::now()->subSeconds($windowSeconds));
    }
}
