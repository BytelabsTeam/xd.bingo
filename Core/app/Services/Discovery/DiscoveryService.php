<?php

namespace App\Services\Discovery;

use App\Contracts\Safety\BlockCheckerInterface;
use App\DTO\Discovery\DiscoveryFiltersData;
use App\DTO\Discovery\ReportUserData;
use App\Enums\AccountStatus;
use App\Enums\DiscoveryListSlot;
use App\Enums\Gender;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Enums\PlanFeatureKey;
use App\Enums\ReportSource;
use App\Enums\ReportStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\DiscoveryListMetaResource;
use App\Http\Resources\DiscoveryListPageResource;
use App\Models\DiscoveryImpression;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Chat\MemberHasChatResolver;
use App\Services\Chat\ViewerDirectChatSessionResolver;
use App\Services\Features\FeatureGateService;
use App\Services\Likes\ViewerLikeStatusResolver;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Plan\PlanGateService;
use App\Services\Presence\MemberPresenceResolver;
use App\Services\Settings\MemberPreferencesService;
use App\Services\Settings\ProductSettingsService;
use App\Services\Settings\SettingsResponseCache;
use App\Support\ApiErrorCode;
use App\Support\MemberPreferencesNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

class DiscoveryService
{
    public function __construct(
        private readonly DiscoveryListCache $cache,
        private readonly ProductSettingsService $settings,
        private readonly BlockCheckerInterface $blocks,
        private readonly NahsenasMetrics $metrics,
        private readonly FeatureGateService $featureGate,
        private readonly PlanGateService $planGate,
        private readonly DiscoveryRankingEngine $rankingEngine,
        private readonly MemberHasChatResolver $hasChatResolver,
        private readonly ViewerDirectChatSessionResolver $viewerChatSessions,
        private readonly MemberPresenceResolver $presenceResolver,
        private readonly ViewerLikeStatusResolver $likeStatus,
        private readonly MemberPreferencesService $preferences,
        private readonly SettingsResponseCache $settingsCache,
    ) {}

    public function getMeta(User $viewer, ?DiscoveryFiltersData $filtersOverride = null): DiscoveryListMetaResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Discovery);

        $pageSize = $this->pageSize();
        $filters = $this->resolveFilters($viewer, $filtersOverride);
        $exhausted = $this->cache->exhaustedState((int) $viewer->id);

        if ($exhausted !== null) {
            return new DiscoveryListMetaResource([
                'period_id' => $exhausted['period_id'],
                'expires_at' => $exhausted['expires_at']->toIso8601String(),
                'refresh_in_seconds' => $this->secondsUntil($exhausted['expires_at']),
                'page_size' => $pageSize,
                'next_page_coins' => 0,
                'max_unlocked_page' => 0,
                'ranking_profile_name' => null,
                'exhausted' => true,
                'filters' => $filters->toArray(),
            ]);
        }

        $feed = $this->ensureFeed($viewer, $filters);
        $feedSize = count($feed['items']);
        $maxPage = max(1, (int) ceil($feedSize / max(1, $pageSize)));

        return new DiscoveryListMetaResource([
            'period_id' => $feed['period_id'],
            'expires_at' => null,
            'refresh_in_seconds' => 0,
            'page_size' => $pageSize,
            'next_page_coins' => 0,
            'max_unlocked_page' => $maxPage,
            'ranking_profile_name' => null,
            'exhausted' => false,
            'filters' => $filters->toArray(),
        ]);
    }

    public function getListPage(
        User $viewer,
        int $page,
        ?DiscoveryFiltersData $filtersOverride = null,
    ): DiscoveryListPageResource|array {
        $this->featureGate->assertFeature($viewer, ProductFeature::Discovery);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementDiscoveryListFetch($page > 1 ? '2+' : '1');
        }

        $pageSize = $this->pageSize();
        $filters = $this->resolveFilters($viewer, $filtersOverride);
        $filterHash = $filters->fingerprint();
        $exhausted = $this->cache->exhaustedState((int) $viewer->id);

        if ($exhausted !== null) {
            return $this->emptyExhaustedPage($viewer, $page, $exhausted['period_id'], $exhausted['expires_at'], $filters);
        }

        $feed = $this->ensureFeed($viewer, $filters);
        $activeCutoff = now()->subMinutes($this->activeWindowMinutes());
        $paidBoosts = $this->selectPaidBoostSlots(
            $viewer,
            $this->excludeIds($viewer),
            $activeCutoff,
            $filters,
        );
        $boostIds = array_column($paidBoosts, 'user_id');
        $organicItems = $this->organicFeedItems($feed['items'], $boostIds);

        // Page 1 always merges live PaidBoost slots — never serve a frozen rendered page here.
        if ($page === 1) {
            $slice = array_slice($organicItems, 0, $pageSize);
            $items = array_values(array_merge($paidBoosts, $this->filterExcludedItems($viewer, $slice)));
            $hasMore = $pageSize < count($organicItems);

            return $this->resolvePagePayload(
                $this->pageResource($viewer, $page, $feed['period_id'], $items, $hasMore, $filters),
            );
        }

        $rendered = $this->cache->getRenderedPage($viewer->id, $page, $filterHash);

        if ($rendered !== null && ! $this->renderedPageMatchesPeriod($rendered, $feed['period_id'])) {
            $this->cache->forgetRenderedPage($viewer->id, $page, $filterHash);
            $rendered = null;
        }

        if ($rendered !== null) {
            $rendered['charged'] = false;
            $rendered['next_page_coins'] = 0;
            $rendered['exhausted'] = false;
            $rendered['expires_at'] = null;
            $rendered['filters'] = $filters->toArray();
            $rendered['items'] = $this->filterRenderedItems(
                $viewer,
                $this->normalizeRenderedItems($rendered['items'] ?? []),
                $boostIds,
            );

            return $this->enrichRenderedItems($viewer, $rendered);
        }

        $offset = ($page - 1) * $pageSize;
        $slice = array_slice($organicItems, $offset, $pageSize);
        $items = $this->filterExcludedItems($viewer, $slice);
        $hasMore = ($offset + $pageSize) < count($organicItems);

        return $this->storeRenderedPage(
            $viewer->id,
            $page,
            $filterHash,
            $this->pageResource($viewer, $page, $feed['period_id'], $items, $hasMore, $filters),
        );
    }

    /**
     * @return array{filters: array{age_min: int|null, age_max: int|null, province_id: int|null, city_id: int|null}|null}
     */
    public function updateFilters(User $viewer, DiscoveryFiltersData $filters): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Discovery);

        $prefs = MemberPreferencesNormalizer::normalize($viewer->member_preferences);
        if ($filters->isEmpty()) {
            unset($prefs['discovery_filters']);
        } else {
            $prefs['discovery_filters'] = [
                'age_min' => $filters->ageMin,
                'age_max' => $filters->ageMax,
                'province_id' => $filters->provinceId,
                'city_id' => $filters->cityId,
            ];
        }

        $viewer->update(['member_preferences' => $prefs]);
        $this->settingsCache->forget((int) $viewer->id);
        if (! $this->cache->isExhausted((int) $viewer->id)) {
            $this->cache->invalidateForViewer((int) $viewer->id);
        }

        return [
            'filters' => $filters->toArray(),
        ];
    }

    /**
     * @return array{exhausted: bool, period_id: string, expires_at: string, refresh_in_seconds: int}
     */
    public function markExhausted(User $viewer): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Discovery);

        $existing = $this->cache->exhaustedState((int) $viewer->id);
        if ($existing !== null) {
            return $this->exhaustedPayload($existing['period_id'], $existing['expires_at']);
        }

        $filters = $this->storedFilters($viewer);
        $cached = $this->cache->getFeed((int) $viewer->id, $filters->fingerprint());
        $periodId = $cached['period_id'] ?? $this->newPeriodId((int) $viewer->id);
        $ttl = $this->exhaustedCooldownSeconds();

        $this->cache->markExhausted((int) $viewer->id, $periodId, $ttl);
        $this->cache->invalidateForViewer((int) $viewer->id);

        $state = $this->cache->exhaustedState((int) $viewer->id);
        if ($state === null) {
            $expiresAt = CarbonImmutable::now('UTC')->addSeconds($ttl);

            return $this->exhaustedPayload($periodId, $expiresAt);
        }

        return $this->exhaustedPayload($state['period_id'], $state['expires_at']);
    }

    /**
     * @return array{seen: bool, user_id: int}
     */
    public function recordCardSeen(User $viewer, int $seenUserId): array
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::Discovery);

        if ((int) $viewer->id === $seenUserId) {
            throw new BusinessRuleException(
                'You cannot mark yourself as seen.',
                ApiErrorCode::DiscoveryCannotSeenSelf,
            );
        }

        DiscoveryImpression::query()->insert([
            'viewer_user_id' => $viewer->id,
            'candidate_user_id' => $seenUserId,
            'created_at' => now(),
        ]);

        return [
            'seen' => true,
            'user_id' => $seenUserId,
        ];
    }

    public function storedFilters(User $viewer): DiscoveryFiltersData
    {
        return DiscoveryFiltersData::fromStoredPreferences($this->preferences->get($viewer));
    }

    private function resolveFilters(User $viewer, ?DiscoveryFiltersData $override): DiscoveryFiltersData
    {
        return $override ?? $this->storedFilters($viewer);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyExhaustedPage(
        User $viewer,
        int $page,
        string $periodId,
        CarbonImmutable $expiresAt,
        DiscoveryFiltersData $filters,
    ): array {
        $resource = $this->pageResource(
            $viewer,
            $page,
            $periodId,
            [],
            false,
            $filters,
            exhausted: true,
            expiresAt: $expiresAt->toIso8601String(),
        );

        return $resource->resolve();
    }

    /**
     * @return array{period_id: string, items: list<array{user_id: int, slot_type: string, is_active_now: bool}>}
     */
    private function ensureFeed(User $viewer, DiscoveryFiltersData $filters): array
    {
        $filterHash = $filters->fingerprint();
        $cached = $this->cache->getFeed((int) $viewer->id, $filterHash);
        if ($cached !== null) {
            return $cached;
        }

        $build = function () use ($viewer, $filters, $filterHash): array {
            $cachedAfterLock = $this->cache->getFeed((int) $viewer->id, $filterHash);
            if ($cachedAfterLock !== null) {
                return $cachedAfterLock;
            }

            $items = $this->buildFeed($viewer, $filters);
            $periodId = $this->newPeriodId((int) $viewer->id);
            $this->cache->putFeed((int) $viewer->id, $items, $periodId, $filterHash);

            return [
                'period_id' => $periodId,
                'items' => $items,
            ];
        };

        if (config('nahsenas.read_model_store', 'redis') === 'array') {
            return $build();
        }

        $lock = Cache::lock("discovery:build:{$viewer->id}:{$filterHash}", 10);

        try {
            $lock->block(5);

            return $build();
        } finally {
            $lock->release();
        }
    }

    /**
     * Organic frozen feed only. PaidBoost is a live page-1 overlay (contract 11.0.1).
     *
     * @return list<array{user_id: int, slot_type: string, is_active_now: bool}>
     */
    private function buildFeed(User $viewer, DiscoveryFiltersData $filters): array
    {
        $excludeIds = $this->excludeIds($viewer);
        $activeCutoff = now()->subMinutes($this->activeWindowMinutes());
        $organicLimit = $this->maxListSize($viewer);

        $candidates = $this->rankingEngine->rankedCandidates(
            $viewer,
            $excludeIds,
            $organicLimit,
            $this->impressionWindowDays(),
            $filters,
        );

        return $candidates
            ->map(function (User $user) use ($activeCutoff): array {
                $received = (int) ($user->discovery_received_count ?? 0);
                $isActiveNow = $user->last_active_at !== null && $user->last_active_at->gte($activeCutoff);
                $slot = $received <= 0
                    ? DiscoveryListSlot::Newcomer
                    : ($isActiveNow ? DiscoveryListSlot::ActiveNow : DiscoveryListSlot::Organic);

                return [
                    'user_id' => $user->id,
                    'slot_type' => $slot->value,
                    'is_active_now' => $isActiveNow,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Live PaidBoost candidates for this viewer. No appear-% lottery, no max-per-page cap,
     * and previously-seen members are still eligible while boosted.
     *
     * @param  list<int>  $excludeIds
     * @return list<array{user_id: int, slot_type: string, is_active_now: bool}>
     */
    private function selectPaidBoostSlots(
        User $viewer,
        array $excludeIds,
        \Carbon\CarbonInterface $activeCutoff,
        DiscoveryFiltersData $filters,
    ): array {
        $query = User::query()
            ->select(['users.id', 'users.last_active_at', 'users.boost_expires_at'])
            ->where('users.onboarding_completed', true)
            ->where('users.account_status', AccountStatus::Active)
            ->where('users.is_admin', false)
            ->where('users.profile_hidden', false)
            ->where('users.break_enabled', false)
            ->whereNotNull('users.boost_expires_at')
            ->where('users.boost_expires_at', '>', now())
            ->when(
                $excludeIds !== [],
                fn ($q) => $q->whereNotIn('users.id', $excludeIds),
            )
            ->tap(fn ($q) => Gender::applyExcludeSameGender($q, $viewer->gender, 'users.gender'));

        $this->rankingEngine->applyDiscoveryFilters($query, $filters);
        $this->rankingEngine->applyPrimaryFaceConstraint($query);

        $query->orderByDesc('users.boost_expires_at');

        /** @var list<User> $candidates */
        $candidates = $query->get()->all();
        if ($candidates === []) {
            return [];
        }

        $selected = [];
        foreach ($candidates as $candidate) {
            $isActiveNow = $candidate->last_active_at !== null && $candidate->last_active_at->gte($activeCutoff);
            $selected[] = [
                'user_id' => (int) $candidate->id,
                'slot_type' => DiscoveryListSlot::PaidBoost->value,
                'is_active_now' => $isActiveNow,
            ];
        }

        return $selected;
    }

    /**
     * @param  list<array{user_id: int, slot_type: string, is_active_now: bool}>  $feedItems
     * @param  list<int>  $boostIds
     * @return list<array{user_id: int, slot_type: string, is_active_now: bool}>
     */
    private function organicFeedItems(array $feedItems, array $boostIds): array
    {
        if ($boostIds === []) {
            return array_values($feedItems);
        }

        $boostSet = array_flip(array_map(static fn ($id): int => (int) $id, $boostIds));

        return array_values(array_filter(
            $feedItems,
            static fn (array $item): bool => ! isset($boostSet[(int) $item['user_id']]),
        ));
    }

    public function reportUser(User $reporter, ReportUserData $data): void
    {
        $this->featureGate->assertFeature($reporter, ProductFeature::Discovery);

        if ((int) $reporter->id === (int) $data->reportedUserId) {
            throw new BusinessRuleException(
                'You cannot report yourself.',
                ApiErrorCode::DiscoveryCannotReportSelf,
            );
        }

        $alreadyOpen = UserReport::query()
            ->where('reporter_id', $reporter->id)
            ->where('reported_user_id', $data->reportedUserId)
            ->where('status', ReportStatus::Open->value)
            ->exists();

        if ($alreadyOpen) {
            throw new BusinessRuleException(
                'You have already reported this user.',
                ApiErrorCode::DiscoveryAlreadyReported,
            );
        }

        UserReport::query()->create([
            'reporter_id' => $reporter->id,
            'reported_user_id' => $data->reportedUserId,
            'source' => ReportSource::Discovery->value,
            'reason' => $data->reason,
            'status' => ReportStatus::Open,
        ]);
    }

    /**
     * @param  array<string, mixed>  $rendered
     */
    private function renderedPageMatchesPeriod(array $rendered, string $periodId): bool
    {
        return (string) ($rendered['period_id'] ?? '') === (string) $periodId;
    }

    private function storeRenderedPage(
        int $viewerId,
        int $page,
        string $filterHash,
        DiscoveryListPageResource $resource,
    ): array {
        $payload = $this->resolvePagePayload($resource);
        $this->cache->putRenderedPage($viewerId, $page, $payload, $filterHash);

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    private function resolvePagePayload(DiscoveryListPageResource $resource): array
    {
        $payload = $resource->resolve();

        if (isset($payload['items']) && $payload['items'] instanceof Collection) {
            $payload['items'] = $payload['items']
                ->map(fn (mixed $item): array => $item instanceof JsonResource ? $item->resolve() : (array) $item)
                ->values()
                ->all();
        }

        return $payload;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeRenderedItems(mixed $items): array
    {
        if ($items instanceof Collection) {
            return $items
                ->map(fn (mixed $item): array => $item instanceof JsonResource ? $item->resolve() : (array) $item)
                ->values()
                ->all();
        }

        return is_array($items) ? array_values($items) : [];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     * @param  list<int>  $boostIds
     * @return list<array<string, mixed>>
     */
    private function filterRenderedItems(User $viewer, array $items, array $boostIds = []): array
    {
        $blocked = array_flip($this->blocks->blockedUserIdsFor($viewer));
        $ids = array_map(static fn (array $item): int => (int) ($item['id'] ?? 0), $items);
        $onBreak = array_flip($this->breakEnabledIds($ids));
        $boostSet = array_flip(array_map(static fn ($id): int => (int) $id, $boostIds));

        return array_values(array_filter(
            $items,
            function (array $item) use ($blocked, $onBreak, $boostSet): bool {
                $userId = (int) ($item['id'] ?? 0);

                return ! isset($blocked[$userId])
                    && ! isset($onBreak[$userId])
                    && ! isset($boostSet[$userId]);
            },
        ));
    }

    /**
     * @param  list<array{user_id: int, slot_type: string, is_active_now: bool}>  $items
     * @return list<array{user_id: int, slot_type: string, is_active_now: bool}>
     */
    private function filterExcludedItems(User $viewer, array $items): array
    {
        $blocked = array_flip($this->blocks->blockedUserIdsFor($viewer));
        $onBreak = array_flip($this->breakEnabledIds(array_column($items, 'user_id')));

        return array_values(array_filter(
            $items,
            fn (array $item): bool => ! isset($blocked[$item['user_id']])
                && ! isset($onBreak[$item['user_id']]),
        ));
    }

    /** @return list<int> */
    private function excludeIds(User $viewer): array
    {
        $blocked = $this->blocks->blockedUserIdsFor($viewer);
        $pendingRequests = $this->blocks->usersWithPendingDirectRequestTo($viewer);

        return array_values(array_unique(array_merge(
            [(int) $viewer->id],
            $blocked,
            $pendingRequests,
        )));
    }

    /**
     * @param  list<int>  $userIds
     * @return list<int>
     */
    private function breakEnabledIds(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $userIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->where('break_enabled', true)
            ->pluck('id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<array{user_id: int, slot_type: string, is_active_now: bool}>  $items
     */
    private function pageResource(
        User $viewer,
        int $page,
        string $periodId,
        array $items,
        bool $hasMore,
        DiscoveryFiltersData $filters,
        bool $exhausted = false,
        ?string $expiresAt = null,
    ): DiscoveryListPageResource {
        $userIds = array_column($items, 'user_id');
        $slotByUser = collect($items)->keyBy('user_id');

        $members = $userIds === []
            ? collect()
            : User::query()
                ->with(['city', 'province', 'ownTags', 'profilePhotos' => fn ($query) => $query->orderBy('sort_order')])
                ->whereIn('id', $userIds)
                ->get()
                ->sortBy(fn (User $u): int => array_search($u->id, $userIds, true))
                ->values();

        $hasChatByUser = $userIds === []
            ? []
            : $this->hasChatResolver->forUserIds($userIds);

        $chatSessionByUser = $userIds === []
            ? []
            : $this->viewerChatSessions->sessionIdsForPartners($viewer, $userIds);

        $presenceByUser = $members->isEmpty()
            ? []
            : $this->presenceResolver->resolveMany($members, $viewer);

        $likedByUser = $userIds === []
            ? []
            : $this->likeStatus->likedMap($viewer, $userIds);

        return new DiscoveryListPageResource([
            'page' => $page,
            'page_size' => $this->pageSize(),
            'items' => $members,
            'slot_by_user' => $slotByUser,
            'has_chat_by_user' => $hasChatByUser,
            'chat_session_by_user' => $chatSessionByUser,
            'presence_by_user' => $presenceByUser,
            'liked_by_user' => $likedByUser,
            'has_more' => $hasMore,
            'charged' => false,
            'period_id' => $periodId,
            'expires_at' => $expiresAt,
            'exhausted' => $exhausted,
            'filters' => $filters->toArray(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enrichRenderedItems(User $viewer, array $payload): array
    {
        $items = $payload['items'] ?? [];
        if (! is_array($items) || $items === []) {
            return $payload;
        }

        $userIds = array_values(array_filter(
            array_map(static fn (array $item): int => (int) ($item['id'] ?? 0), $items),
            static fn (int $id): bool => $id > 0,
        ));

        if ($userIds === []) {
            return $payload;
        }

        $flags = $this->hasChatResolver->forUserIds($userIds);
        $sessions = $this->viewerChatSessions->sessionIdsForPartners($viewer, $userIds);
        $likedByUser = $this->likeStatus->likedMap($viewer, $userIds);

        $subjects = User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'last_active_at', 'member_preferences']);

        $presenceByUser = $this->presenceResolver->resolveMany($subjects, $viewer);

        $payload['items'] = array_map(function (array $item) use ($flags, $sessions, $presenceByUser, $likedByUser): array {
            $id = (int) ($item['id'] ?? 0);
            $item['has_chat'] = $flags[$id] ?? false;
            $item['chat_session_id'] = $sessions[$id] ?? null;
            $item['presence'] = $presenceByUser[$id] ?? null;
            $item['liked'] = $likedByUser[$id] ?? false;

            return $item;
        }, $items);

        return $payload;
    }

    /**
     * @return array{exhausted: bool, period_id: string, expires_at: string, refresh_in_seconds: int}
     */
    private function exhaustedPayload(string $periodId, CarbonImmutable $expiresAt): array
    {
        return [
            'exhausted' => true,
            'period_id' => $periodId,
            'expires_at' => $expiresAt->toIso8601String(),
            'refresh_in_seconds' => $this->secondsUntil($expiresAt),
        ];
    }

    private function newPeriodId(int $viewerId): string
    {
        return 'dfeed_'.$viewerId.'_'.bin2hex(random_bytes(6));
    }

    private function secondsUntil(CarbonImmutable $expiresAt): int
    {
        return max(0, $expiresAt->getTimestamp() - now()->getTimestamp());
    }

    private function pageSize(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::DiscoveryPageSize, 50));
    }

    private function maxListSize(User $viewer): int
    {
        $global = max(1, $this->settings->getInt(ProductSettingKey::DiscoveryMaxListSize, 200));
        $planCap = $this->planGate->quotaLimit($viewer, PlanFeatureKey::DiscoveryProfiles);
        if ($planCap === null) {
            return $global;
        }

        return max(1, min($global, $planCap));
    }

    private function exhaustedCooldownSeconds(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::DiscoveryExhaustedCooldownMinutes, 1440)) * 60;
    }

    private function impressionWindowDays(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::DiscoveryImpressionWindowDays, 7));
    }

    private function activeWindowMinutes(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::DiscoveryActiveUserWindowMinutes, 15));
    }
}
