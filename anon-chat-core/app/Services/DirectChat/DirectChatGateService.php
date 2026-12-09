<?php

namespace App\Services\DirectChat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\PlanFeatureKey;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatSessionResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Chat\ChatSessionContextCache;
use App\Services\Chat\ChatSessionDeleteService;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Plan\PlanGateService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use App\Support\JalaliDateFormatter;
use Illuminate\Support\Facades\DB;

class DirectChatGateService
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_REJECTED = 'rejected';

    public const SYSTEM_EVENT_ACCEPTED = 'DirectChatAccepted';

    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly ChatInboxService $inbox,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly ChatSessionDeleteService $sessionDeletes,
        private readonly PlanGateService $planGate,
        private readonly ChatSessionContextCache $sessionContext,
    ) {}

    /**
     * @return array{
     *     status: string,
     *     initiator_id: int|null,
     *     accepted_at: string|null,
     *     rejected_at: string|null
     * }
     */
    public function resolveGate(ChatSession $session): array
    {
        $metadata = $this->sessionMetadata($session);
        $gate = $metadata['direct_chat_gate'] ?? null;

        if (! is_array($gate) || ! isset($gate['status'])) {
            return [
                'status' => self::STATUS_ACCEPTED,
                'initiator_id' => isset($gate['initiator_id']) ? (int) $gate['initiator_id'] : null,
                'accepted_at' => null,
                'rejected_at' => null,
            ];
        }

        return [
            'status' => (string) $gate['status'],
            'initiator_id' => isset($gate['initiator_id']) ? (int) $gate['initiator_id'] : null,
            'accepted_at' => isset($gate['accepted_at']) ? (string) $gate['accepted_at'] : null,
            'rejected_at' => isset($gate['rejected_at']) ? (string) $gate['rejected_at'] : null,
        ];
    }

    public function isDirectChatSession(ChatSession $session): bool
    {
        if ($session->isDirectChat()) {
            return true;
        }

        $raw = $session->getAttributes()['product_line'] ?? null;

        return $raw === ChatProductLine::DirectChat
            || $raw === ChatProductLine::DirectChat->value;
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionMetadata(ChatSession $session): array
    {
        // Session context cache reconstitutes models via attributes; always prefer DB
        // metadata for gate decisions so stale/incomplete cache cannot skip the gate.
        if ($session->exists && $session->getKey() !== null) {
            $dbMeta = ChatSession::query()->whereKey($session->getKey())->value('metadata');
            if (is_string($dbMeta)) {
                $decoded = json_decode($dbMeta, true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }
            if (is_array($dbMeta)) {
                return $dbMeta;
            }
        }

        return is_array($session->metadata) ? $session->metadata : [];
    }

    /**
     * @return array{
     *     status: string,
     *     initiator_id: int|null,
     *     viewer_is_initiator: bool,
     *     can_compose: bool,
     *     show_resend_cta: bool,
     *     show_accept_prompt: bool
     * }|null
     */
    public function resourcePayload(ChatSession $session, ?User $viewer): ?array
    {
        if (! $this->isDirectChatSession($session)) {
            return null;
        }

        $gate = $this->resolveGate($session);
        $initiatorId = $gate['initiator_id'];
        $viewerId = $viewer?->id;
        $viewerIsInitiator = $viewerId !== null && $initiatorId !== null && (int) $viewerId === $initiatorId;
        $pending = $gate['status'] === self::STATUS_PENDING
            && $session->status === ChatSessionStatus::Active;

        return [
            'status' => $gate['status'],
            'initiator_id' => $initiatorId,
            'viewer_is_initiator' => $viewerIsInitiator,
            'can_compose' => $gate['status'] === self::STATUS_ACCEPTED
                && $session->status === ChatSessionStatus::Active,
            'show_resend_cta' => $pending && $viewerIsInitiator,
            'show_accept_prompt' => $pending && $viewerId !== null && ! $viewerIsInitiator,
        ];
    }

    public function isPending(ChatSession $session): bool
    {
        return $this->resolveGate($session)['status'] === self::STATUS_PENDING;
    }

    public function isRejected(ChatSession $session): bool
    {
        return $this->resolveGate($session)['status'] === self::STATUS_REJECTED;
    }

    public function isAccepted(ChatSession $session): bool
    {
        return $this->resolveGate($session)['status'] === self::STATUS_ACCEPTED;
    }

    public function canComposeNormally(ChatSession $session): bool
    {
        return $this->isDirectChatSession($session)
            && $this->isAccepted($session)
            && $session->status === ChatSessionStatus::Active;
    }

    /**
     * @return array{status: string, initiator_id: int}
     */
    public function pendingGateMetadata(User $initiator): array
    {
        return [
            'status' => self::STATUS_PENDING,
            'initiator_id' => (int) $initiator->id,
            'accepted_at' => null,
            'rejected_at' => null,
        ];
    }

    /**
     * @return array{status: string, initiator_id: int|null, accepted_at: string|null, rejected_at: null}
     */
    public function acceptedGateMetadata(?User $initiator = null, ?int $initiatorId = null): array
    {
        return [
            'status' => self::STATUS_ACCEPTED,
            'initiator_id' => $initiatorId ?? ($initiator?->id !== null ? (int) $initiator->id : null),
            'accepted_at' => now()->toIso8601String(),
            'rejected_at' => null,
        ];
    }

    public function stampAccepted(ChatSession $session, ?User $initiator = null): ChatSession
    {
        $metadata = is_array($session->metadata) ? $session->metadata : [];
        $existing = is_array($metadata['direct_chat_gate'] ?? null) ? $metadata['direct_chat_gate'] : [];
        $initiatorId = $initiator?->id
            ?? (isset($existing['initiator_id']) ? (int) $existing['initiator_id'] : null);

        $metadata['direct_chat_gate'] = $this->acceptedGateMetadata(
            initiatorId: $initiatorId,
        );
        $session->metadata = $metadata;
        $session->save();

        return $session->fresh(['memberOne', 'memberTwo']) ?? $session;
    }

    /**
     * Validate sender may use POST /direct-chat/messages and charge for pending follow-ups.
     */
    public function assertAndChargeForDirectChatApi(User $sender, ChatSession $session, User $target): void
    {
        if (! $this->isDirectChatSession($session)) {
            return;
        }

        $gate = $this->resolveGate($session);

        if ($gate['status'] === self::STATUS_REJECTED) {
            throw new BusinessRuleException(
                'This direct chat was declined.',
                ApiErrorCode::DirectChatDeclined,
            );
        }

        if ($gate['status'] !== self::STATUS_PENDING) {
            return;
        }

        $initiatorId = $gate['initiator_id'];
        if ($initiatorId === null || (int) $sender->id !== $initiatorId) {
            throw new BusinessRuleException(
                'You must accept this direct chat before sending messages.',
                ApiErrorCode::DirectChatAwaitingAcceptance,
            );
        }

        $this->planGate->assertAndConsume($sender, PlanFeatureKey::DirectMessage);
    }

    public function assertComposerAllowed(User $sender, ChatSession $session): void
    {
        if (! $this->isDirectChatSession($session)) {
            return;
        }

        $gate = $this->resolveGate($session);

        if ($gate['status'] === self::STATUS_REJECTED) {
            throw new BusinessRuleException(
                'This direct chat was declined.',
                ApiErrorCode::DirectChatDeclined,
            );
        }

        if ($gate['status'] === self::STATUS_PENDING) {
            throw new BusinessRuleException(
                'This direct chat is awaiting acceptance.',
                ApiErrorCode::DirectChatAwaitingAcceptance,
            );
        }
    }

    public function accept(User $recipient, ChatSession $session): ChatSessionResource
    {
        $this->assertRecipient($recipient, $session);

        $gate = $this->resolveGate($session);
        if ($gate['status'] !== self::STATUS_PENDING) {
            throw new BusinessRuleException(
                'This direct chat is no longer awaiting acceptance.',
                ApiErrorCode::DirectChatNotPending,
            );
        }

        if ($session->status !== ChatSessionStatus::Active) {
            throw new BusinessRuleException(
                'This direct chat is no longer awaiting acceptance.',
                ApiErrorCode::DirectChatNotPending,
            );
        }

        $acceptedAt = now();

        DB::transaction(function () use ($session, $gate, $acceptedAt): void {
            $metadata = $this->sessionMetadata($session);
            $metadata['direct_chat_gate'] = [
                'status' => self::STATUS_ACCEPTED,
                'initiator_id' => $gate['initiator_id'],
                'accepted_at' => $acceptedAt->toIso8601String(),
                'rejected_at' => null,
            ];
            $session->forceFill(['metadata' => $metadata])->save();

            $this->postAcceptedSystemMessage($session->fresh() ?? $session, $acceptedAt);
        });

        $fresh = $session->fresh(['memberOne', 'memberTwo']);
        $this->sessionContext->forget((int) $session->id);
        $this->inbox->upsertForSession($fresh);

        return new ChatSessionResource($fresh, $recipient);
    }

    public function reject(User $recipient, ChatSession $session): ChatSessionResource
    {
        $this->assertRecipient($recipient, $session);

        $gate = $this->resolveGate($session);
        if ($gate['status'] !== self::STATUS_PENDING) {
            throw new BusinessRuleException(
                'This direct chat is no longer awaiting acceptance.',
                ApiErrorCode::DirectChatNotPending,
            );
        }

        $rejectedAt = now();

        DB::transaction(function () use ($session, $gate, $rejectedAt): void {
            $metadata = $this->sessionMetadata($session);
            $metadata['direct_chat_gate'] = [
                'status' => self::STATUS_REJECTED,
                'initiator_id' => $gate['initiator_id'],
                'accepted_at' => null,
                'rejected_at' => $rejectedAt->toIso8601String(),
            ];

            $session->forceFill([
                'status' => ChatSessionStatus::Ended,
                'ended_at' => $rejectedAt,
                'metadata' => $metadata,
            ])->save();
        });

        try {
            $this->sessionDeletes->delete($recipient, $session->fresh() ?? $session, forBoth: false);
        } catch (BusinessRuleException $e) {
            if ($e->errorCode !== ApiErrorCode::ChatNoInboxEntry->value) {
                throw $e;
            }
        }

        $this->sessionContext->forget((int) $session->id);
        $fresh = $session->fresh(['memberOne', 'memberTwo']);

        return new ChatSessionResource($fresh, $recipient);
    }

    private function assertRecipient(User $user, ChatSession $session): void
    {
        if (! $this->isDirectChatSession($session) || ! $session->includesUser($user)) {
            throw new BusinessRuleException(
                'You are not part of this conversation.',
                ApiErrorCode::ChatNotParticipant,
            );
        }

        $gate = $this->resolveGate($session);
        $initiatorId = $gate['initiator_id'];

        if ($initiatorId !== null && (int) $user->id === $initiatorId) {
            throw new BusinessRuleException(
                'Only the recipient can perform this action.',
                ApiErrorCode::DirectChatOnlyRecipient,
            );
        }

        if ($initiatorId === null) {
            throw new BusinessRuleException(
                'Only the recipient can perform this action.',
                ApiErrorCode::DirectChatOnlyRecipient,
            );
        }
    }

    private function postAcceptedSystemMessage(ChatSession $session, \DateTimeInterface $acceptedAt): void
    {
        $jalali = JalaliDateFormatter::format($acceptedAt);
        $bodyFa = str_replace(
            '{date}',
            $jalali,
            (string) $this->settings->get(
                ProductSettingKey::LikeMatchSystemMessageFa,
                'شما در تاریخ {date} با همدیگر مچ شدید',
            ),
        );
        $bodyEn = str_replace(
            '{date}',
            $jalali,
            (string) $this->settings->get(
                ProductSettingKey::LikeMatchSystemMessageEn,
                'You matched with each other on {date}',
            ),
        );

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => $bodyFa,
            'system_event' => self::SYSTEM_EVENT_ACCEPTED,
            'metadata' => [
                'body_fa' => $bodyFa,
                'body_en' => $bodyEn,
                'date' => $jalali,
                'matched_via_like' => false,
            ],
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);
        $this->messageDelivery->deliver($message->id);
        $this->inbox->upsertForSession($session->fresh(['memberOne', 'memberTwo']), $message);
    }
}
