<?php

namespace App\Services\Chat;

use App\Contracts\Safety\BlockCheckerInterface;
use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatMessageAcceptedResource;
use App\Jobs\PersistChatMessageJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Services\Support\SupportAgentRegistry;
use App\Services\Profile\PrimaryFaceGate;
use App\Support\ApiErrorCode;
use App\Support\DeletedAccountLabel;
use Illuminate\Support\Facades\Log;

class ChatOutboundPipeline
{
    public function __construct(
        private readonly ChatSessionAccessGuard $accessGuard,
        private readonly ChatClientMessageIdempotencyStore $idempotency,
        private readonly ChatDeletedClientMessageTombstoneStore $tombstones,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly SupportAgentRegistry $supportAgents,
        private readonly ChatOutboundPersistService $persist,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    /**
     * Ephemeral broadcast + DB persist + post-persist side effects (inline in Reverb handler).
     */
    public function finalizeWsAcceptance(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        float $acceptedAt,
    ): void {
        $clientMessageId = (string) $payload->clientMessageId;

        if ($this->tombstones->has($session->id, $clientMessageId)) {
            return;
        }

        if ($this->idempotency->getMessageId($session->id, $clientMessageId) === null) {
            $ephemeral = $this->buildEphemeralMessage($sender, $session, $payload);
            $this->publishEphemeral($session, $ephemeral, $sender, $clientMessageId);
        }

        $result = $this->persist->persist($session->id, $sender->id, $payload, $acceptedAt);

        if ($result === 'reply_parent_pending') {
            PersistChatMessageJob::dispatch($session->id, $sender->id, $payload, $acceptedAt)
                ->delay(now()->addSeconds(2));
        }
    }

    public function acceptOutboundMessage(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        bool $allowPendingDirectChatInitiator = false,
    ): ChatMessageAcceptedResource {
        $this->primaryFaceGate->assertReady($sender);
        $this->assertCanSend($sender, $session, $payload, $allowPendingDirectChatInitiator);

        $this->dispatchAcceptance($sender, $session, $payload, viaWebSocket: false);

        return new ChatMessageAcceptedResource([
            'client_message_id' => (string) $payload->clientMessageId,
            'session_id' => $session->id,
            'status' => 'accepted',
        ]);
    }

    public function tryAcceptOutboundMessage(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
    ): bool {
        try {
            $this->primaryFaceGate->assertReady($sender);
            $this->assertCanSend($sender, $session, $payload);
        } catch (BusinessRuleException $e) {
            Log::info('realtime.client_event.send_message_rejected', [
                'user_id' => $sender->id,
                'session_id' => $session->id,
                'client_message_id' => (string) $payload->clientMessageId,
                'message' => $e->getMessage(),
            ]);

            return false;
        }

        try {
            $this->dispatchAcceptance($sender, $session, $payload, viaWebSocket: true);
        } catch (\Throwable $e) {
            Log::warning('realtime.client_event.send_message_failed', [
                'user_id' => $sender->id,
                'session_id' => $session->id,
                'client_message_id' => (string) $payload->clientMessageId,
                'message' => $e->getMessage(),
            ]);

            return false;
        }

        return true;
    }

    private function dispatchAcceptance(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        bool $viaWebSocket,
    ): void {
        $clientMessageId = (string) $payload->clientMessageId;
        $sessionId = $session->id;

        if ($this->tombstones->has($sessionId, $clientMessageId)) {
            return;
        }

        $existingMessageId = $this->idempotency->getMessageId($sessionId, $clientMessageId);
        if ($existingMessageId !== null) {
            $this->schedulePersist($sessionId, $sender->id, $payload, microtime(true), $viaWebSocket);

            return;
        }

        if ($this->idempotency->isPending($sessionId, $clientMessageId)) {
            $this->schedulePersist($sessionId, $sender->id, $payload, microtime(true), $viaWebSocket);

            return;
        }

        if (! $this->idempotency->markPending($sessionId, $clientMessageId, $sender->id)) {
            if ($this->idempotency->isPending($sessionId, $clientMessageId)) {
                $this->schedulePersist($sessionId, $sender->id, $payload, microtime(true), $viaWebSocket);
            }

            return;
        }

        $acceptedAt = microtime(true);

        if ($viaWebSocket) {
            $session->loadMissing(['memberOne', 'memberTwo']);
            $this->finalizeWsAcceptance($sender, $session, $payload, $acceptedAt);

            return;
        }

        $ephemeral = $this->buildEphemeralMessage($sender, $session, $payload);

        $this->publishEphemeral($session, $ephemeral, $sender, $clientMessageId);

        PersistChatMessageJob::dispatch($sessionId, $sender->id, $payload, $acceptedAt);
    }

    private function schedulePersist(
        int $sessionId,
        int $senderId,
        MessagePayload $payload,
        float $acceptedAt,
        bool $viaWebSocket,
    ): void {
        if ($viaWebSocket) {
            $session = ChatSession::query()
                ->with(['memberOne', 'memberTwo'])
                ->find($sessionId);
            $sender = User::query()->find($senderId);

            if ($session && $sender) {
                $this->finalizeWsAcceptance($sender, $session, $payload, $acceptedAt);
            }

            return;
        }

        PersistChatMessageJob::dispatch($sessionId, $senderId, $payload, $acceptedAt);
    }

    private function publishEphemeral(
        ChatSession $session,
        ChatMessage $message,
        User $sender,
        string $clientMessageId,
    ): void {
        if ($session->product_line === ChatProductLine::Support) {
            $this->realtime->chatMessageSent($session, $message, $sender, null, $clientMessageId);

            if ($session->member_one_id === $sender->id) {
                foreach ($this->supportAgents->allSupportAgentIds() as $agentId) {
                    $agent = User::query()->find($agentId);
                    if ($agent) {
                        $this->realtime->chatMessage($session, $message, $agent, null, $clientMessageId);
                    }
                }

                return;
            }

            $member = $session->memberOne;
            if ($member) {
                $this->realtime->chatMessage($session, $message, $member, null, $clientMessageId);
            }

            foreach ($this->supportAgents->allSupportAgentIds() as $agentId) {
                if ($agentId === $sender->id) {
                    continue;
                }
                $agent = User::query()->find($agentId);
                if ($agent) {
                    $this->realtime->chatMessage($session, $message, $agent, null, $clientMessageId);
                }
            }

            return;
        }

        $recipient = $session->member_one_id === $sender->id
            ? $session->memberTwo
            : $session->memberOne;

        if ($recipient) {
            $this->realtime->chatMessage($session, $message, $recipient, null, $clientMessageId);
        }

        $this->realtime->chatMessageSent($session, $message, $sender, null, $clientMessageId);
    }

    private function buildEphemeralMessage(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
    ): ChatMessage {
        $message = new ChatMessage([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'reply_to_message_id' => $this->resolveEphemeralReplyToMessageId($session, $payload),
            'content_type' => $payload->contentType,
            'body' => $payload->body,
            'media_ref' => $payload->mediaRef,
            'media_kind' => $payload->mediaKind,
            'media_view_mode' => $payload->mediaViewMode,
            'media_view_duration_seconds' => $payload->mediaViewDurationSeconds,
            'created_at' => now(),
        ]);

        $message->setRelation('session', $session);

        $replyToMessageId = $message->reply_to_message_id;
        if ($replyToMessageId !== null) {
            $parent = ChatMessage::query()->find($replyToMessageId);
            if ($parent && $parent->session_id === $session->id && $parent->content_type !== MessageContentType::System) {
                $message->setRelation('replyTo', $parent);
            }
        }

        return $message;
    }

    private function resolveEphemeralReplyToMessageId(ChatSession $session, MessagePayload $payload): ?int
    {
        if ($payload->replyToMessageId !== null && $payload->replyToMessageId > 0) {
            return $payload->replyToMessageId;
        }

        $clientId = $payload->replyToClientMessageId;
        if ($clientId === null || $clientId === '') {
            return null;
        }

        return $this->idempotency->getMessageId($session->id, $clientId);
    }

    private function assertCanSend(
        User $sender,
        ChatSession $session,
        MessagePayload $payload,
        bool $allowPendingDirectChatInitiator = false,
    ): void {
        if ($payload->clientMessageId === null || $payload->clientMessageId === '') {
            throw new BusinessRuleException(
                'client_message_id is required.',
                ApiErrorCode::ChatCannotSend,
            );
        }

        if (! $this->accessGuard->userCanAccessSession($sender, $session)) {
            throw new BusinessRuleException(
                'You are not part of this conversation.',
                ApiErrorCode::ChatNotParticipant,
            );
        }

        $partner = $session->isSupport() ? null : $session->partnerOf($sender);
        if ($partner && DeletedAccountLabel::isDeleted($partner)) {
            throw new BusinessRuleException(
                'This account has been deleted. You can no longer send messages in this conversation.',
                ApiErrorCode::ChatPartnerDeleted,
            );
        }

        if ($session->status !== ChatSessionStatus::Active) {
            throw new BusinessRuleException(
                'You cannot send messages in this conversation right now.',
                ApiErrorCode::ChatCannotSend,
            );
        }

        if ($session->isSupport()) {
            if ($session->member_one_id !== $sender->id && ! $this->supportAgents->isSupportAgent($sender)) {
                throw new BusinessRuleException(
                    'You cannot send messages in this conversation right now.',
                    ApiErrorCode::ChatCannotSend,
                );
            }
        } elseif (! $session->includesUser($sender)) {
            throw new BusinessRuleException(
                'You cannot send messages in this conversation right now.',
                ApiErrorCode::ChatCannotSend,
            );
        }

        $partner = $session->isSupport() ? null : $session->partnerOf($sender);
        if ($partner) {
            app(BlockCheckerInterface::class)->assertNotBlocked($sender, $partner);
        }

        if ($session->isDirectChat()
            || ($session->getAttributes()['product_line'] ?? null) === ChatProductLine::DirectChat->value
            || $session->product_line === ChatProductLine::DirectChat
        ) {
            $gate = app(\App\Services\DirectChat\DirectChatGateService::class);
            if ($allowPendingDirectChatInitiator && $gate->isPending($session)) {
                $resolved = $gate->resolveGate($session);
                $initiatorId = $resolved['initiator_id'];
                if ($initiatorId !== null && (int) $sender->id === $initiatorId) {
                    return;
                }
            }
            $gate->assertComposerAllowed($sender, $session);
        }
    }
}
