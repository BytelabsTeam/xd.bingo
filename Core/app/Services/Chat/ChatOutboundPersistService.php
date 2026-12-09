<?php

namespace App\Services\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Contracts\Safety\BlockCheckerInterface;
use App\Events\Realtime\ChatMessagePersistedBroadcast;
use App\Events\Realtime\ChatMessagePersistedQueuedBroadcast;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Observability\NahsenasMetrics;
use App\Services\ReadModels\RedisReadModelStore;
use App\Services\Realtime\ReverbClientEventScope;
use App\Services\Support\SupportAgentRegistry;
use App\Services\Support\SupportMessageSenderMask;
use App\Support\ApiErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Log;

class ChatOutboundPersistService
{
    public const int MAX_REPLY_PARENT_RETRIES = 15;

    public function __construct(
        private readonly ChatService $chat,
        private readonly ChatClientMessageIdempotencyStore $idempotency,
        private readonly ChatDeletedClientMessageTombstoneStore $tombstones,
        private readonly ChatPendingEditStore $pendingEdits,
        private readonly ChatMessageEditService $edits,
        private readonly NahsenasMetrics $metrics,
        private readonly RedisReadModelStore $readModels,
        private readonly ChatMessageListCache $messageListCache,
        private readonly ChatInboxListCache $inboxListCache,
        private readonly SupportAgentRegistry $supportAgents,
        private readonly ChatMessagePostPersistSideEffects $postPersistSideEffects,
    ) {}

    /**
     * @return 'persisted'|'already_persisted'|'reply_parent_pending'|'skipped'
     */
    public function persist(
        int $sessionId,
        int $senderId,
        MessagePayload $payload,
        float $acceptedAt,
        int $replyParentRetryAttempt = 0,
    ): string {
        $clientMessageId = $payload->clientMessageId;
        if ($clientMessageId === null) {
            return 'skipped';
        }

        if ($this->tombstones->has($sessionId, $clientMessageId)) {
            $this->pendingEdits->forget($sessionId, $clientMessageId);
            $existingId = $this->idempotency->getMessageId($sessionId, $clientMessageId);
            if ($existingId !== null) {
                $message = ChatMessage::withTrashed()->find($existingId);
                if ($message && ! $message->trashed() && $message->session_id === $sessionId) {
                    $message->delete();
                }
            } else {
                $this->idempotency->forget($sessionId, $clientMessageId);
            }

            return 'skipped';
        }

        $existingId = $this->idempotency->getMessageId($sessionId, $clientMessageId);
        if ($existingId !== null) {
            $this->broadcastPersistedIfNeeded($existingId, $sessionId, $senderId, $clientMessageId);

            return 'already_persisted';
        }

        $session = ChatSession::query()
            ->with(['memberOne', 'memberTwo'])
            ->find($sessionId);

        $sender = User::query()->find($senderId);

        if (! $session || ! $sender) {
            $this->idempotency->forget($sessionId, $clientMessageId);

            return 'skipped';
        }

        // Re-check after accept: block / End can land between ephemeral broadcast and persist.
        $session->refresh();
        $session->load(['memberOne', 'memberTwo']);
        if ($session->status !== ChatSessionStatus::Active) {
            $this->idempotency->forget($sessionId, $clientMessageId);
            Log::info('chat.persist_skipped_session_not_active', [
                'session_id' => $sessionId,
                'sender_id' => $senderId,
                'client_message_id' => $clientMessageId,
                'status' => $session->status?->value,
            ]);

            return 'skipped';
        }

        if (! $session->isSupport()) {
            $partner = $session->partnerOf($sender);
            if ($partner !== null) {
                try {
                    app(BlockCheckerInterface::class)->assertNotBlocked($sender, $partner);
                } catch (BusinessRuleException $e) {
                    if ($e->errorCode === ApiErrorCode::SafetyBlocked->value) {
                        $this->idempotency->forget($sessionId, $clientMessageId);
                        Log::info('chat.persist_skipped_blocked', [
                            'session_id' => $sessionId,
                            'sender_id' => $senderId,
                            'client_message_id' => $clientMessageId,
                        ]);

                        return 'skipped';
                    }

                    throw $e;
                }
            }
        }

        if ($this->chat->isReplyParentPending($session, $payload, $this->idempotency)) {
            if ($replyParentRetryAttempt < self::MAX_REPLY_PARENT_RETRIES) {
                return 'reply_parent_pending';
            }
        }

        $replyTo = $this->chat->resolveReplyTargetForOutbound($session, $payload, $this->idempotency);

        try {
            $message = $this->chat->persistOutboundMessage($sender, $session, $payload, $replyTo);
        } catch (UniqueConstraintViolationException $e) {
            // Another persist for this client id got there first. The check above could
            // not see it because getMessageId() reports null while the key still reads
            // `pending`, so the unique index is what stops the duplicate row. Adopt the
            // winner instead of failing: the sender is still waiting to learn its id.
            $existing = ChatMessage::withTrashed()
                ->where('session_id', $sessionId)
                ->where('client_message_id', $clientMessageId)
                ->first();

            if ($existing === null) {
                $this->idempotency->forget($sessionId, $clientMessageId);

                throw $e;
            }

            $this->idempotency->markPersisted($sessionId, $clientMessageId, $existing->id);
            $this->broadcastPersistedIfNeeded($existing->id, $sessionId, $senderId, $clientMessageId);

            return 'already_persisted';
        } catch (\Throwable $e) {
            // Safe to release now: a retry that finds the row already inserted resolves
            // through the unique-violation branch above rather than inserting again.
            $this->idempotency->forget($sessionId, $clientMessageId);

            throw $e;
        }

        if ($this->tombstones->has($sessionId, $clientMessageId)) {
            $this->pendingEdits->forget($sessionId, $clientMessageId);
            $message->delete();
            $this->idempotency->markPersisted($sessionId, $clientMessageId, $message->id);

            return 'skipped';
        }

        if ($replyTo !== null) {
            $message->setRelation('replyTo', $replyTo);
        }

        $this->edits->applyPendingEditAfterPersist($session, $message, $clientMessageId);

        $this->idempotency->markPersisted($sessionId, $clientMessageId, $message->id);

        $this->publishPersisted($session, $message, $sender, $clientMessageId);

        $this->readModels->setRecentSessionId($sender->id, $session->id);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementChatMessageSent(
                $session->product_line->value,
                $message->content_type->value,
            );
            $this->metrics->recordChatPersistLatency(microtime(true) - $acceptedAt);
        }

        $this->postPersistSideEffects->run($session, $message, $sender);

        return 'persisted';
    }

    private function broadcastPersistedIfNeeded(
        int $messageId,
        int $sessionId,
        int $senderId,
        string $clientMessageId,
    ): void {
        if ($this->tombstones->has($sessionId, $clientMessageId)) {
            $message = ChatMessage::withTrashed()->find($messageId);
            if ($message && ! $message->trashed() && $message->session_id === $sessionId) {
                $message->delete();
            }

            return;
        }

        $message = ChatMessage::query()->with(['replyTo', 'session.memberOne', 'session.memberTwo'])->find($messageId);
        if (! $message || $message->session_id !== $sessionId) {
            return;
        }

        $session = $message->session;
        $sender = User::query()->find($senderId);
        if (! $session || ! $sender) {
            return;
        }

        $this->publishPersisted($session, $message, $sender, $clientMessageId);
    }

    private function publishPersisted(
        ChatSession $session,
        ChatMessage $message,
        User $sender,
        string $clientMessageId,
    ): void {
        $payload = $this->buildPersistedPayload($message, $clientMessageId, $sender, $session);

        if (ReverbClientEventScope::active()) {
            ChatMessagePersistedQueuedBroadcast::dispatch($session->id, $payload);
        } else {
            broadcast(new ChatMessagePersistedBroadcast($session->id, $payload));
        }

        if ($session->product_line === ChatProductLine::Support) {
            $participantIds = array_values(array_unique(array_filter(array_merge(
                [$session->member_one_id],
                $this->supportAgents->allSupportAgentIds(),
            ))));
            $this->messageListCache->invalidateForSessionParticipants($session->id, ...$participantIds);
            $this->inboxListCache->invalidateForUsers(...$participantIds);

            return;
        }

        $recipient = $session->member_one_id === $sender->id
            ? $session->memberTwo
            : $session->memberOne;

        if ($recipient) {
            $this->messageListCache->invalidateForSessionParticipants($session->id, $sender->id, $recipient->id);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function buildPersistedPayload(
        ChatMessage $message,
        string $clientMessageId,
        User $sender,
        ChatSession $session,
    ): array {
        $mask = app(SupportMessageSenderMask::class);

        $replyTo = null;
        if ($message->relationLoaded('replyTo') && $message->replyTo) {
            $replyTo = [
                'id' => $message->replyTo->id,
                'sender_id' => $mask->maskSenderIdForViewer($sender, $session, $message->replyTo->sender_id),
                'content_type' => $message->replyTo->content_type->value,
                'body' => $message->replyTo->body,
                'media_ref' => $message->replyTo->media_ref,
                'media_kind' => $message->replyTo->media_kind?->value,
            ];
        }

        return [
            'client_message_id' => $clientMessageId,
            'id' => $message->id,
            'session_id' => $message->session_id,
            'sender_id' => $mask->maskSenderIdForViewer($sender, $session, $message->sender_id),
            'content_type' => $message->content_type->value,
            'body' => $message->body,
            'media_ref' => $message->media_ref,
            'media_kind' => $message->media_kind?->value,
            'media_view_mode' => $message->media_view_mode?->value ?? 'Normal',
            'media_view_duration_seconds' => $message->media_view_duration_seconds,
            'reply_to_message_id' => $message->reply_to_message_id,
            'reply_to' => $replyTo,
            'created_at' => $message->created_at?->toIso8601String(),
            'edited_at' => $message->edited_at?->toIso8601String(),
            'is_edited' => $message->edited_at !== null,
        ];
    }
}
