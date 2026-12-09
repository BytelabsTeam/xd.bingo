<?php

namespace App\Services\ProfileViews;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\MemberEventType;
use App\Enums\PlanFeatureKey;
use App\Enums\ProductFeature;
use App\Enums\PublicProfileContext;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ProfileViewReceivedItemResource;
use App\Http\Resources\ProfileViewRecordResultResource;
use App\Http\Resources\ProfileViewUnlockResultResource;
use App\Http\Resources\PublicProfileResource;
use App\Models\ChatSession;
use App\Models\MemberProfileView;
use App\Models\User;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Likes\ViewerLikeStatusResolver;
use App\Services\Plan\PlanGateService;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\Safety\SafetyService;
use App\Support\ApiErrorCode;
use App\Support\DeletedAccountLabel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

class ProfileViewService
{
    public function __construct(
        private readonly FeatureGateService $featureGate,
        private readonly SafetyService $safety,
        private readonly PlanGateService $planGate,
        private readonly ProfileViewsReceivedListCache $listCache,
        private readonly IntegrationEventDispatcher $events,
        private readonly ViewerLikeStatusResolver $likeStatus,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    /** @return array<string, mixed> */
    public function meta(User $viewer): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::ProfileViews);

        $lockedCount = MemberProfileView::query()
            ->where('viewed_id', $viewer->id)
            ->whereNull('unlocked_at')
            ->whereNotIn('viewer_id', $this->safety->blockedUserIdsFor($viewer))
            ->whereHas('viewer', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->count();

        $visibleCount = count($this->visibleReceivedViews($viewer));

        return [
            'unlock_remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::ProfileViewUnlock),
            'received_visible_count' => $visibleCount,
            'received_locked_count' => $lockedCount,
        ];
    }

    /**
     * Count of views the viewer actually sees on the received list
     * (same rules as GET /profile-views/received and meta.received_visible_count).
     * Returns 0 when the profile_views feature is off — never throws feature.disabled.
     */
    public function receivedCount(User $viewer): int
    {
        if (! $this->featureGate->canUseFeature($viewer, ProductFeature::ProfileViews)) {
            return 0;
        }

        $cached = $this->listCache->get($viewer->id);
        if ($cached !== null) {
            return count($cached['items'] ?? []);
        }

        return $this->countVisibleReceivedViews($viewer);
    }

    /** @return array<string, mixed> */
    public function receivedList(User $viewer): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::ProfileViews);

        $cached = $this->listCache->get($viewer->id);
        if ($cached !== null) {
            return $cached;
        }

        $payload = $this->buildReceivedListPayload($viewer);
        $this->listCache->put($viewer->id, $payload);

        return $payload;
    }

    public function record(User $actor, User $target): ProfileViewRecordResultResource
    {
        $this->featureGate->assertFeature($actor, ProductFeature::ProfileViews);
        $this->primaryFaceGate->assertReady($actor);

        if ((int) $actor->id === (int) $target->id) {
            throw new BusinessRuleException(
                'You cannot record a view of your own profile.',
                ApiErrorCode::ProfileViewSelf,
            );
        }

        if (DeletedAccountLabel::isDeleted($target)) {
            throw new NotFoundHttpException('Profile not found.');
        }

        $this->safety->assertNotBlocked($actor, $target);

        $isFirstView = false;
        $profileViewId = null;
        $lastViewedAt = null;

        DB::transaction(function () use ($actor, $target, &$isFirstView, &$profileViewId, &$lastViewedAt): void {
            $existing = MemberProfileView::query()
                ->where('viewer_id', $actor->id)
                ->where('viewed_id', $target->id)
                ->lockForUpdate()
                ->first();

            $now = now();

            if ($existing === null) {
                $view = MemberProfileView::query()->create([
                    'viewer_id' => $actor->id,
                    'viewed_id' => $target->id,
                    'last_viewed_at' => $now,
                ]);
                $isFirstView = true;
                $profileViewId = $view->id;
                $lastViewedAt = $view->last_viewed_at;
            } else {
                $existing->last_viewed_at = $now;
                $existing->save();
                $profileViewId = $existing->id;
                $lastViewedAt = $existing->last_viewed_at;
            }
        });

        $this->listCache->forget((int) $target->id);

        if ($isFirstView) {
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::ProfileViewed, $target, [
                'profile_view_id' => $profileViewId,
                'from_user_id' => $actor->id,
                'preview' => 'Someone viewed your profile — open the app to see who',
            ]);
        }

        return new ProfileViewRecordResultResource([
            'profile_view_id' => $profileViewId,
            'viewed_user_id' => $target->id,
            'created' => $isFirstView,
            'last_viewed_at' => $lastViewedAt?->toIso8601String(),
        ]);
    }

    public function unlock(User $viewer, MemberProfileView $view): ProfileViewUnlockResultResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::ProfileViews);

        if ((int) $view->viewed_id !== (int) $viewer->id) {
            throw new BusinessRuleException(
                'Profile view not found.',
                ApiErrorCode::ProfileViewNotFound,
            );
        }

        if ($view->isUnlocked()) {
            throw new BusinessRuleException(
                'This profile view is already unlocked.',
                ApiErrorCode::ProfileViewAlreadyUnlocked,
            );
        }

        $viewerUser = User::query()->findOrFail($view->viewer_id);

        if (DeletedAccountLabel::isDeleted($viewerUser)) {
            throw new NotFoundHttpException('Profile not found.');
        }

        $this->safety->assertNotBlocked($viewer, $viewerUser);

        $this->planGate->assertAndConsume($viewer, PlanFeatureKey::ProfileViewUnlock);

        DB::transaction(function () use ($view): void {
            $view->unlocked_at = now();
            $view->save();
        });

        $this->listCache->forget((int) $viewer->id);

        $view->refresh()->load(['viewer.province', 'viewer.city', 'viewer.profilePhotos', 'viewer.ownTags']);

        $item = $this->mapViewItem($view, $viewer);

        return new ProfileViewUnlockResultResource([
            'item' => $item,
            'unlock_remaining' => $this->planGate->remaining($viewer->fresh() ?? $viewer, PlanFeatureKey::ProfileViewUnlock),
        ]);
    }

    /**
     * @return list<MemberProfileView>
     */
    private function visibleReceivedViews(User $viewer): array
    {
        $blocked = $this->safety->blockedUserIdsFor($viewer);

        $views = MemberProfileView::query()
            ->where('viewed_id', $viewer->id)
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('viewer_id', $blocked))
            ->whereHas('viewer', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->with(['viewer.province', 'viewer.city', 'viewer.profilePhotos', 'viewer.ownTags'])
            ->orderByDesc('last_viewed_at')
            ->get();

        $directChatPartnerIds = $this->directChatPartnerIds($viewer);

        return $views
            ->filter(function (MemberProfileView $view) use ($directChatPartnerIds): bool {
                if (! $view->isUnlocked()) {
                    return true;
                }

                if ($view->chat_session_id !== null) {
                    return false;
                }

                return ! in_array((int) $view->viewer_id, $directChatPartnerIds, true);
            })
            ->values()
            ->all();
    }

    private function countVisibleReceivedViews(User $viewer): int
    {
        $blocked = $this->safety->blockedUserIdsFor($viewer);
        $directChatPartnerIds = $this->directChatPartnerIds($viewer);

        return (int) MemberProfileView::query()
            ->where('viewed_id', $viewer->id)
            ->when($blocked !== [], fn ($q) => $q->whereNotIn('viewer_id', $blocked))
            ->whereHas('viewer', fn ($q) => $q->where('account_status', AccountStatus::Active))
            ->where(function ($q) use ($directChatPartnerIds): void {
                $q->whereNull('unlocked_at')
                    ->orWhere(function ($unlocked) use ($directChatPartnerIds): void {
                        $unlocked->whereNotNull('unlocked_at')
                            ->whereNull('chat_session_id')
                            ->when(
                                $directChatPartnerIds !== [],
                                fn ($q2) => $q2->whereNotIn('viewer_id', $directChatPartnerIds),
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
        $views = $this->visibleReceivedViews($viewer);
        $viewerIds = array_map(
            fn (MemberProfileView $view): int => (int) $view->viewer_id,
            $views,
        );
        $likedMap = $this->likeStatus->likedMap($viewer, $viewerIds);

        $items = [];
        foreach ($views as $view) {
            $items[] = $this->mapViewItem(
                $view,
                $viewer,
                $likedMap[(int) $view->viewer_id] ?? false,
            )->resolve();
        }

        return [
            'items' => $items,
            'unlock_remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::ProfileViewUnlock),
        ];
    }

    private function mapViewItem(
        MemberProfileView $view,
        User $owner,
        ?bool $liked = null,
    ): ProfileViewReceivedItemResource {
        $counterparty = $view->viewer;
        $unlocked = $view->isUnlocked();
        $context = $unlocked
            ? PublicProfileContext::ProfileViewUnlocked
            : PublicProfileContext::ProfileViewReceived;

        $liked ??= $this->likeStatus->hasLiked($owner, $counterparty);

        if ($unlocked && $view->chat_session_id === null) {
            $existing = $this->findDirectChat($owner->id, (int) $view->viewer_id);
            if ($existing !== null) {
                $view->chat_session_id = $existing->id;
                $view->save();
            }
        }

        $profile = new PublicProfileResource(
            $counterparty,
            $context,
            null,
            null,
            null,
            $liked,
            $view,
        );

        return new ProfileViewReceivedItemResource($view, $profile);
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
