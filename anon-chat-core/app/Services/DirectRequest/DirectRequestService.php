<?php

namespace App\Services\DirectRequest;

use App\Contracts\Safety\BlockCheckerInterface;
use App\DTO\DirectRequest\SendDirectRequestData;
use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\MemberEventType;
use App\Enums\ProductSettingKey;
use App\Enums\ProductFeature;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\DirectRequestResource;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\AiMatch\AiMatchService;
use App\Services\Chat\ChatInboxService;
use App\Services\DirectChat\DirectMessageSessionResolver;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use App\Support\DeletedAccountLabel;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class DirectRequestService
{
    public function __construct(
        private readonly BlockCheckerInterface $blocks,
        private readonly ProductSettingsService $settings,
        private readonly IntegrationEventDispatcher $events,
        private readonly DirectMessageSessionResolver $dmSessions,
        private readonly ChatInboxService $inbox,
        private readonly NahsenasMetrics $metrics,
        private readonly FeatureGateService $featureGate,
        private readonly DirectRequestIncomingCache $incomingCache,
        private readonly AiMatchService $aiMatch,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    public function send(User $sender, SendDirectRequestData $data): DirectRequestResource
    {
        $this->featureGate->assertFeature($sender, ProductFeature::DirectChat);
        $this->primaryFaceGate->assertReady($sender);

        $target = User::query()->findOrFail($data->targetUserId);

        if ((int) $sender->id === (int) $target->id) {
            throw new BusinessRuleException(
                'You cannot send a chat request to yourself.',
                ApiErrorCode::ChatRequestSelf,
            );
        }

        if (DeletedAccountLabel::isDeleted($target)) {
            throw new NotFoundHttpException('Profile not found.');
        }

        $this->blocks->assertNotBlocked($sender, $target);

        $existing = ChatSession::query()
            ->directRequests()
            ->whereIn('request_status', [ChatRequestStatus::Pending, ChatRequestStatus::Waiting])
            ->where('initiator_id', $sender->id)
            ->where('recipient_id', $target->id)
            ->exists();

        if ($existing) {
            throw new BusinessRuleException(
                'You already have a pending chat request with this member.',
                ApiErrorCode::ChatRequestAlreadyExists,
            );
        }

        $maxPending = $this->maxOutgoingPending();
        $outgoingPendingCount = $this->countOutgoingPending($sender);
        if ($outgoingPendingCount >= $maxPending) {
            throw new BusinessRuleException(
                'You have too many pending chat requests.',
                ApiErrorCode::ChatRequestPendingLimit,
                ['max' => $maxPending],
            );
        }

        $ttlHours = $this->settings->getInt(ProductSettingKey::DirectRequestTtlHours, 48);

        $session = DB::transaction(function () use ($sender, $target, $ttlHours): ChatSession {
            return ChatSession::query()->create([
                'product_line' => ChatProductLine::DirectRequest,
                'status' => ChatSessionStatus::Ended,
                'initiator_id' => $sender->id,
                'recipient_id' => $target->id,
                'member_one_id' => $target->id,
                'member_two_id' => $sender->id,
                'request_status' => ChatRequestStatus::Pending,
                'request_expires_at' => now()->addHours($ttlHours),
            ]);
        });

        $this->events->dispatchToAllLinkedPlatforms(MemberEventType::ChatRequestReceived, $target, [
            'request_id' => $session->id,
            'from_user_id' => $sender->id,
        ]);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementDirectRequest('created');
        }

        $this->incomingCache->forget((int) $target->id);

        $this->aiMatch->unlockActiveChatPartners($sender, $target);

        return new DirectRequestResource($session);
    }

    public function listIncoming(User $user, bool $includeAccepted = false): AnonymousResourceCollection|array
    {
        if (! $includeAccepted) {
            $cached = $this->incomingCache->get((int) $user->id);
            if ($cached !== null) {
                return $cached;
            }
        }

        $statuses = $includeAccepted
            ? [ChatRequestStatus::Pending, ChatRequestStatus::Waiting, ChatRequestStatus::Accepted]
            : [ChatRequestStatus::Pending, ChatRequestStatus::Waiting];

        $sessions = ChatSession::query()
            ->directRequests()
            ->where('recipient_id', $user->id)
            ->whereIn('request_status', $statuses)
            ->whereHas('initiator', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $collection = $this->mapRequestResources($sessions);

        if (! $includeAccepted) {
            $payload = $collection->response()->getData(true);
            $this->incomingCache->put((int) $user->id, $payload);

            return $payload;
        }

        return $collection;
    }

    public function listOutgoing(User $user): AnonymousResourceCollection
    {
        $sessions = ChatSession::query()
            ->directRequests()
            ->where('initiator_id', $user->id)
            ->whereHas('recipient', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->orderByDesc('created_at')
            ->get();

        return $this->mapRequestResources($sessions);
    }

    /** @return array{incoming: list<array<string, mixed>>, outgoing: list<array<string, mixed>>, limits: array{max_outgoing_pending: int, outgoing_pending_count: int, can_send: bool}} */
    public function listPending(User $user): array
    {
        $incoming = ChatSession::query()
            ->directRequests()
            ->where('recipient_id', $user->id)
            ->where('request_status', ChatRequestStatus::Pending)
            ->whereHas('initiator', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->orderByDesc('created_at')
            ->get();

        $outgoing = ChatSession::query()
            ->directRequests()
            ->where('initiator_id', $user->id)
            ->whereIn('request_status', [ChatRequestStatus::Pending, ChatRequestStatus::Waiting])
            ->whereHas('recipient', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->orderByDesc('created_at')
            ->get();

        $outgoingPendingCount = $outgoing->count();
        $maxPending = $this->maxOutgoingPending();

        return [
            'incoming' => $this->mapRequestResources($incoming)->resolve(),
            'outgoing' => $this->mapRequestResources($outgoing)->resolve(),
            'limits' => [
                'max_outgoing_pending' => $maxPending,
                'outgoing_pending_count' => $outgoingPendingCount,
                'can_send' => $outgoingPendingCount < $maxPending,
            ],
        ];
    }

    public function get(User $user, ChatSession $session): DirectRequestResource
    {
        $this->assertParticipant($user, $session);

        return new DirectRequestResource($session, $this->directChatSessionIdFor($session));
    }

    public function accept(User $recipient, ChatSession $session): DirectRequestResource
    {
        $this->featureGate->assertFeature($recipient, ProductFeature::DirectChat);
        $this->primaryFaceGate->assertReady($recipient);

        $this->assertRecipient($recipient, $session);

        if ($session->request_status !== ChatRequestStatus::Pending) {
            throw new BusinessRuleException(
                'This chat request is no longer pending.',
                ApiErrorCode::ChatRequestNotPending,
            );
        }

        $initiator = User::query()->findOrFail($session->initiator_id);
        $this->blocks->assertNotBlocked($recipient, $initiator);

        return DB::transaction(function () use ($recipient, $session, $initiator): DirectRequestResource {
            $session->update(['request_status' => ChatRequestStatus::Accepted]);

            $dmSession = $this->dmSessions->resolveOrCreateSession($initiator, $recipient, chargeDirectMessage: false);
            $this->inbox->upsertForSession($dmSession->fresh(['memberOne', 'memberTwo']));

            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::ChatRequestUpdated, $initiator, [
                'request_id' => $session->id,
                'status' => ChatRequestStatus::Accepted->value,
                'chat_session_id' => $dmSession->id,
            ]);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementDirectRequest('accepted');
            }

            $this->invalidateIncomingCacheForSession($session);

            $fresh = $session->fresh(['memberOne', 'memberTwo']);

            return new DirectRequestResource($fresh, $dmSession->id);
        });
    }

    public function reject(User $recipient, ChatSession $session): DirectRequestResource
    {
        $this->assertRecipient($recipient, $session);

        if ($session->request_status !== ChatRequestStatus::Pending) {
            throw new BusinessRuleException(
                'This chat request is no longer pending.',
                ApiErrorCode::ChatRequestNotPending,
            );
        }

        $session->update(['request_status' => ChatRequestStatus::Rejected]);

        $this->notifyInitiator($session, ChatRequestStatus::Rejected);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementDirectRequest('rejected');
        }

        $this->invalidateIncomingCacheForSession($session);

        return new DirectRequestResource($session->fresh());
    }

    public function cancel(User $actor, ChatSession $session): DirectRequestResource
    {
        $this->assertParticipant($actor, $session);

        if ($session->initiator_id !== $actor->id) {
            throw new BusinessRuleException(
                'Only the sender can cancel this chat request.',
                ApiErrorCode::ChatRequestOnlySenderCancel,
            );
        }

        if (! in_array($session->request_status, [ChatRequestStatus::Pending, ChatRequestStatus::Waiting], true)) {
            throw new BusinessRuleException(
                'This chat request can no longer be cancelled.',
                ApiErrorCode::ChatRequestCannotCancel,
            );
        }

        $session->update(['request_status' => ChatRequestStatus::Cancelled]);

        $this->notifyInitiator($session, ChatRequestStatus::Cancelled);

        $this->invalidateIncomingCacheForSession($session);

        return new DirectRequestResource($session->fresh());
    }

    public function expireDueRequests(): int
    {
        $expiring = ChatSession::query()
            ->directRequests()
            ->where('request_status', ChatRequestStatus::Pending)
            ->where('request_expires_at', '<', now())
            ->get();

        if ($expiring->isEmpty()) {
            return 0;
        }

        $count = ChatSession::query()
            ->whereIn('id', $expiring->pluck('id'))
            ->update(['request_status' => ChatRequestStatus::Expired]);

        foreach ($expiring as $session) {
            $this->notifyInitiator($session->fresh(), ChatRequestStatus::Expired);
        }

        if ($this->metrics->enabled() && $count > 0) {
            for ($i = 0; $i < $count; $i++) {
                $this->metrics->incrementDirectRequest('expired');
            }
        }

        return $count;
    }

    private function maxOutgoingPending(): int
    {
        return $this->settings->getInt(ProductSettingKey::DirectRequestMaxPendingOutgoing, 3);
    }

    private function countOutgoingPending(User $sender): int
    {
        return ChatSession::query()
            ->directRequests()
            ->where('initiator_id', $sender->id)
            ->whereIn('request_status', [ChatRequestStatus::Pending, ChatRequestStatus::Waiting])
            ->count();
    }

    private function assertParticipant(User $user, ChatSession $session): void
    {
        if (! $session->isDirectRequest() || ! in_array($user->id, [$session->initiator_id, $session->recipient_id], true)) {
            throw new BusinessRuleException(
                'You are not part of this chat request.',
                ApiErrorCode::ChatRequestNotParticipant,
            );
        }
    }

    private function assertRecipient(User $user, ChatSession $session): void
    {
        if ($session->recipient_id !== $user->id) {
            throw new BusinessRuleException(
                'Only the recipient can perform this action.',
                ApiErrorCode::ChatRequestOnlyRecipient,
            );
        }
    }

    private function notifyInitiator(ChatSession $session, ChatRequestStatus $status): void
    {
        $initiator = User::query()->find($session->initiator_id);
        if ($initiator) {
            $payload = [
                'request_id' => $session->id,
                'status' => $status->value,
            ];

            if ($status === ChatRequestStatus::Accepted) {
                $chatSessionId = $this->directChatSessionIdFor($session);
                if ($chatSessionId !== null) {
                    $payload['chat_session_id'] = $chatSessionId;
                }
            }

            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::ChatRequestUpdated, $initiator, $payload);
        }
    }

    /**
     * @param  Collection<int, ChatSession>  $sessions
     */
    private function mapRequestResources(Collection $sessions): AnonymousResourceCollection
    {
        $chatSessionIds = $this->resolveDirectChatSessionIds($sessions);

        return DirectRequestResource::collection(
            $sessions->map(
                fn (ChatSession $session): DirectRequestResource => new DirectRequestResource(
                    $session,
                    $chatSessionIds[$session->id] ?? null,
                ),
            ),
        );
    }

    /**
     * @param  Collection<int, ChatSession>  $sessions
     * @return array<int, int>
     */
    private function resolveDirectChatSessionIds(Collection $sessions): array
    {
        $accepted = $sessions->filter(
            fn (ChatSession $session): bool => $session->request_status === ChatRequestStatus::Accepted
                && $session->initiator_id
                && $session->recipient_id,
        );

        if ($accepted->isEmpty()) {
            return [];
        }

        $pairKeys = $accepted
            ->map(fn (ChatSession $session): string => $this->directChatPairKey(
                (int) $session->initiator_id,
                (int) $session->recipient_id,
            ))
            ->unique()
            ->values()
            ->all();

        $dmSessions = ChatSession::query()
            ->directChat()
            ->whereIn('direct_chat_pair_key', $pairKeys)
            ->get(['id', 'direct_chat_pair_key']);

        $idByPairKey = $dmSessions->keyBy('direct_chat_pair_key')->map->id->all();

        $map = [];
        foreach ($accepted as $session) {
            $pairKey = $this->directChatPairKey((int) $session->initiator_id, (int) $session->recipient_id);
            if (isset($idByPairKey[$pairKey])) {
                $map[$session->id] = (int) $idByPairKey[$pairKey];
            }
        }

        return $map;
    }

    private function directChatSessionIdFor(ChatSession $requestSession): ?int
    {
        if ($requestSession->request_status !== ChatRequestStatus::Accepted
            || ! $requestSession->initiator_id
            || ! $requestSession->recipient_id) {
            return null;
        }

        return ChatSession::query()
            ->directChat()
            ->where(
                'direct_chat_pair_key',
                $this->directChatPairKey((int) $requestSession->initiator_id, (int) $requestSession->recipient_id),
            )
            ->value('id');
    }

    private function directChatPairKey(int $userAId, int $userBId): string
    {
        [$memberOneId, $memberTwoId] = $userAId < $userBId
            ? [$userAId, $userBId]
            : [$userBId, $userAId];

        return $memberOneId.':'.$memberTwoId;
    }

    private function invalidateIncomingCacheForSession(ChatSession $session): void
    {
        if ($session->recipient_id) {
            $this->incomingCache->forget((int) $session->recipient_id);
        }
    }
}
