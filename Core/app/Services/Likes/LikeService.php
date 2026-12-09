<?php

namespace App\Services\Likes;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\MemberEventType;
use App\Enums\MessageContentType;
use App\Enums\PlanFeatureKey;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Enums\PublicProfileContext;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\LikeReceivedItemResource;
use App\Http\Resources\LikeResultResource;
use App\Http\Resources\LikeUnlockResultResource;
use App\Http\Resources\PublicProfileResource;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberLike;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\DirectChat\DirectMessageSessionResolver;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Plan\PlanGateService;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\Safety\SafetyService;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use App\Support\DeletedAccountLabel;
use App\Support\JalaliDateFormatter;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class LikeService
{
    public function __construct(
        private readonly FeatureGateService $featureGate,
        private readonly SafetyService $safety,
        private readonly PlanGateService $planGate,
        private readonly LikesReceivedListCache $listCache,
        private readonly DirectMessageSessionResolver $dmSessions,
        private readonly ChatInboxService $inbox,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly ProductSettingsService $settings,
        private readonly IntegrationEventDispatcher $events,
        private readonly ViewerLikeStatusResolver $likeStatus,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    /** @return array<string, mixed> */
    public function meta(User $viewer): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Likes);

        $lockedCount = MemberLike::query()
            ->where('liked_id', $viewer->id)
            ->whereNull('unlocked_at')
            ->whereNotIn('liker_id', $this->safety->blockedUserIdsFor($viewer))
            ->whereHas('liker', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->count();

        $visibleCount = count($this->visibleReceivedLikes($viewer));

        return [
            'send_remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::LikeSend),
            'unlock_remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::LikeUnlock),
            'received_visible_count' => $visibleCount,
            'received_locked_count' => $lockedCount,
        ];
    }

    /**
     * Count of likes the viewer actually sees on the received list
     * (same rules as GET /likes/received and meta.received_visible_count).
     * Returns 0 when the likes feature is off — never throws feature.disabled.
     */
    public function receivedCount(User $viewer): int
    {
        if (! $this->featureGate->canUseFeature($viewer, ProductFeature::Likes)) {
            return 0;
        }

        $cached = $this->listCache->get($viewer->id);
        if ($cached !== null) {
            return count($cached['items'] ?? []);
        }

        return $this->countVisibleReceivedLikes($viewer);
    }

    /** @return array<string, mixed> */
    public function receivedList(User $viewer): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Likes);

        $cached = $this->listCache->get($viewer->id);
        if ($cached !== null) {
            return $cached;
        }

        $payload = $this->buildReceivedListPayload($viewer);
        $this->listCache->put($viewer->id, $payload);

        return $payload;
    }

    public function hasLiked(User $actor, User $target): bool
    {
        return $this->likeStatus->hasLiked($actor, $target);
    }

    /**
     * Whether the viewer has already liked each target (one query).
     *
     * @param  list<int>  $targetIds
     * @return array<int, bool>
     */
    public function likedMap(User $viewer, array $targetIds): array
    {
        return $this->likeStatus->likedMap($viewer, $targetIds);
    }

    public function like(User $actor, User $target): LikeResultResource
    {
        $this->featureGate->assertFeature($actor, ProductFeature::Likes);
        $this->primaryFaceGate->assertReady($actor);

        if ((int) $actor->id === (int) $target->id) {
            throw new BusinessRuleException(
                'You cannot like yourself.',
                ApiErrorCode::LikeSelf,
            );
        }

        if (DeletedAccountLabel::isDeleted($target)) {
            throw new NotFoundHttpException('Profile not found.');
        }

        $this->safety->assertNotBlocked($actor, $target);

        if ($this->hasLiked($actor, $target)) {
            throw new BusinessRuleException(
                'You have already liked this member.',
                ApiErrorCode::LikeAlreadyLiked,
            );
        }

        $this->planGate->assertAndConsume($actor, PlanFeatureKey::LikeSend);
        $matched = false;
        $chatSessionId = null;
        $alreadyChatting = false;
        $likeId = null;

        DB::transaction(function () use ($actor, $target, &$matched, &$chatSessionId, &$alreadyChatting, &$likeId): void {
            $like = MemberLike::query()->create([
                'liker_id' => $actor->id,
                'liked_id' => $target->id,
            ]);

            $likeId = $like->id;

            $counterpart = MemberLike::query()
                ->where('liker_id', $target->id)
                ->where('liked_id', $actor->id)
                ->lockForUpdate()
                ->first();

            if ($counterpart !== null) {
                $existingSession = $this->findDirectChat((int) $actor->id, (int) $target->id);
                $session = $this->completeMutualMatch($actor, $target, $like, $counterpart);
                $matched = true;
                $chatSessionId = $session->id;
                $alreadyChatting = $existingSession !== null;
            }
        });

        $this->listCache->forgetPair((int) $actor->id, (int) $target->id);

        if ($matched) {
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::LikesMatched, $target, [
                'like_id' => $likeId,
                'from_user_id' => $actor->id,
                'from_display_name' => $actor->display_name,
                'chat_session_id' => $chatSessionId,
                'preview' => $actor->display_name
                    ? 'You matched with '.$actor->display_name
                    : 'You have a new match',
            ]);
        } else {
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::LikedYou, $target, [
                'like_id' => $likeId,
                'from_user_id' => $actor->id,
                'from_display_name' => $actor->display_name,
                'preview' => $actor->display_name
                    ? $actor->display_name.' liked you'
                    : 'Someone liked you',
            ]);
        }

        return new LikeResultResource([
            'like_id' => $likeId,
            'liked_user_id' => $target->id,
            'matched' => $matched,
            'chat_session_id' => $chatSessionId,
            'already_chatting' => $alreadyChatting,
            'send_remaining' => $this->planGate->remaining($actor->fresh() ?? $actor, PlanFeatureKey::LikeSend),
        ]);
    }

    public function unlock(User $viewer, MemberLike $like): LikeUnlockResultResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Likes);

        if ((int) $like->liked_id !== (int) $viewer->id) {
            throw new BusinessRuleException(
                'Like not found.',
                ApiErrorCode::LikeNotFound,
            );
        }

        if ($like->isUnlocked()) {
            throw new BusinessRuleException(
                'This like is already unlocked.',
                ApiErrorCode::LikeAlreadyUnlocked,
            );
        }

        $liker = User::query()->findOrFail($like->liker_id);

        if (DeletedAccountLabel::isDeleted($liker)) {
            throw new NotFoundHttpException('Profile not found.');
        }

        $this->safety->assertNotBlocked($viewer, $liker);

        $this->planGate->assertAndConsume($viewer, PlanFeatureKey::LikeUnlock);

        DB::transaction(function () use ($like): void {
            $like->unlocked_at = now();
            $like->save();
        });

        $this->listCache->forget((int) $viewer->id);

        $like->refresh()->load(['liker.province', 'liker.city', 'liker.profilePhotos', 'liker.ownTags']);

        $item = $this->mapLikeItem($like, $viewer);

        return new LikeUnlockResultResource([
            'item' => $item,
            'unlock_remaining' => $this->planGate->remaining($viewer->fresh() ?? $viewer, PlanFeatureKey::LikeUnlock),
        ]);
    }

    private function completeMutualMatch(
        User $a,
        User $b,
        MemberLike $likeAb,
        MemberLike $likeBa,
    ): ChatSession {
        $now = now();

        foreach ([$likeAb, $likeBa] as $like) {
            if ($like->unlocked_at === null) {
                $like->unlocked_at = $now;
            }
            $like->matched_at = $now;
            $like->save();
        }

        $session = $this->dmSessions->resolveOrCreateSession(
            $a,
            $b,
            payer: $a,
            chargeDirectMessage: false,
            requireDirectChatFeature: false,
        );

        $metadata = is_array($session->metadata) ? $session->metadata : [];
        $metadata['matched_via_like'] = true;
        $metadata['matched_at'] = $now->toIso8601String();
        $existingGate = is_array($metadata['direct_chat_gate'] ?? null) ? $metadata['direct_chat_gate'] : [];
        $metadata['direct_chat_gate'] = [
            'status' => 'accepted',
            'initiator_id' => $existingGate['initiator_id'] ?? (int) $a->id,
            'accepted_at' => $now->toIso8601String(),
            'rejected_at' => null,
        ];
        $session->metadata = $metadata;
        $session->save();

        $likeAb->chat_session_id = $session->id;
        $likeAb->save();
        $likeBa->chat_session_id = $session->id;
        $likeBa->save();

        $this->postMatchSystemMessage($session, $now);
        $this->inbox->upsertForSession($session->fresh(['memberOne', 'memberTwo']));

        return $session;
    }

    private function postMatchSystemMessage(ChatSession $session, \DateTimeInterface $matchedAt): void
    {
        $jalali = JalaliDateFormatter::format($matchedAt);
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
            'system_event' => 'MatchedViaLike',
            'metadata' => [
                'body_fa' => $bodyFa,
                'body_en' => $bodyEn,
                'date' => $jalali,
                'matched_via_like' => true,
            ],
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);
        $this->messageDelivery->deliver($message->id);
        $this->inbox->upsertForSession($session->fresh(['memberOne', 'memberTwo']), $message);
    }

    /**
     * @return list<MemberLike>
     */
    private function visibleReceivedLikes(User $viewer): array
    {
        $blocked = $this->safety->blockedUserIdsFor($viewer);

        $likes = MemberLike::query()
            ->where('liked_id', $viewer->id)
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('liker_id', $blocked))
            ->whereHas('liker', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->with(['liker.province', 'liker.city', 'liker.profilePhotos', 'liker.ownTags'])
            ->orderByDesc('created_at')
            ->get();

        $directChatPartnerIds = $this->directChatPartnerIds($viewer);

        return $likes
            ->filter(function (MemberLike $like) use ($directChatPartnerIds): bool {
                if (! $like->isUnlocked()) {
                    return true;
                }

                if ($like->chat_session_id !== null) {
                    return false;
                }

                return ! in_array((int) $like->liker_id, $directChatPartnerIds, true);
            })
            ->values()
            ->all();
    }

    /**
     * Lightweight count for bootstrap / badges — no liker relation eager-loads.
     */
    private function countVisibleReceivedLikes(User $viewer): int
    {
        $blocked = $this->safety->blockedUserIdsFor($viewer);
        $directChatPartnerIds = $this->directChatPartnerIds($viewer);

        return (int) MemberLike::query()
            ->where('liked_id', $viewer->id)
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('liker_id', $blocked))
            ->whereHas('liker', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->where(function ($q) use ($directChatPartnerIds): void {
                $q->whereNull('unlocked_at')
                    ->orWhere(function ($unlocked) use ($directChatPartnerIds): void {
                        $unlocked->whereNotNull('unlocked_at')
                            ->whereNull('chat_session_id')
                            ->when(
                                $directChatPartnerIds !== [],
                                fn ($q2) => $q2->whereNotIn('liker_id', $directChatPartnerIds),
                            );
                    });
            })
            ->count();
    }

    /** @return list<int> */
    private function directChatPartnerIds(User $viewer): array
    {
        return ChatSession::query()
            ->where('product_line', ChatProductLine::DirectChat)
            ->where(function ($q) use ($viewer): void {
                $q->where('member_one_id', $viewer->id)
                    ->orWhere('member_two_id', $viewer->id);
            })
            ->get()
            ->map(function (ChatSession $session) use ($viewer): ?int {
                if ((int) $session->member_one_id === (int) $viewer->id) {
                    return (int) $session->member_two_id;
                }

                if ((int) $session->member_two_id === (int) $viewer->id) {
                    return (int) $session->member_one_id;
                }

                return null;
            })
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    private function buildReceivedListPayload(User $viewer): array
    {
        $likes = $this->visibleReceivedLikes($viewer);
        $likerIds = array_map(
            fn (MemberLike $like): int => (int) $like->liker_id,
            $likes,
        );
        $likedMap = $this->likedMap($viewer, $likerIds);

        $items = [];
        foreach ($likes as $like) {
            $items[] = $this->mapLikeItem(
                $like,
                $viewer,
                $likedMap[(int) $like->liker_id] ?? false,
            )->resolve();
        }

        return [
            'items' => $items,
            'unlock_remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::LikeUnlock),
            'send_remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::LikeSend),
        ];
    }

    private function mapLikeItem(MemberLike $like, User $viewer, ?bool $liked = null): LikeReceivedItemResource
    {
        $liker = $like->liker;
        $unlocked = $like->isUnlocked();
        $context = $unlocked
            ? PublicProfileContext::LikeUnlocked
            : PublicProfileContext::LikeReceived;

        $liked ??= $this->hasLiked($viewer, $liker);

        // Attach like meta onto the profile payload via a temporary property
        // consumed by PublicProfileResource when $memberLike is passed.
        $profile = new PublicProfileResource($liker, $context, null, $like, null, $liked);

        // If unlocked and a DirectChat already exists, stamp chat_session_id for clients.
        if ($unlocked && $like->chat_session_id === null) {
            $existing = $this->findDirectChat($viewer->id, (int) $like->liker_id);
            if ($existing !== null) {
                $like->chat_session_id = $existing->id;
                $like->save();
            }
        }

        return new LikeReceivedItemResource($like, $profile);
    }

    private function findDirectChat(int $userAId, int $userBId): ?ChatSession
    {
        [$one, $two] = $userAId < $userBId ? [$userAId, $userBId] : [$userBId, $userAId];

        return ChatSession::query()
            ->directChat()
            ->where('member_one_id', $one)
            ->where('member_two_id', $two)
            ->first();
    }
}
