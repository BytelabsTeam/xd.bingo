<?php

namespace App\Services\AiMatch;

use App\Contracts\Safety\BlockCheckerInterface;
use App\Enums\ProductSettingKey;
use App\Enums\ProductFeature;
use App\Enums\PublicProfileContext;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AiMatchListAcceptedResource;
use App\Http\Resources\AiMatchListMetaResource;
use App\Http\Resources\AiMatchListResource;
use App\Http\Resources\AiMatchUnlockResultResource;
use App\Http\Resources\PublicProfileResource;
use App\Jobs\GenerateAiMatchListJob;
use App\Models\AiMatchListEntry;
use App\Models\User;
use App\Services\Chat\ActiveDirectChatPartnerResolver;
use App\Services\Features\FeatureGateService;
use App\Services\Likes\ViewerLikeStatusResolver;
use App\Services\Matching\MatchScoreService;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AiMatchService
{
    private const FREE_PHOTO_RANK = 1;

    public function __construct(
        private readonly AiMatchPeriod $period,
        private readonly AiMatchListCache $listCache,
        private readonly MatchScoreService $matchScore,
        private readonly ProductSettingsService $settings,
        private readonly BlockCheckerInterface $blocks,
        private readonly ActiveDirectChatPartnerResolver $activeDirectChat,
        private readonly NahsenasMetrics $metrics,
        private readonly FeatureGateService $featureGate,
        private readonly ViewerLikeStatusResolver $likeStatus,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    public function getMeta(User $viewer): AiMatchListMetaResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::AiMatch);

        $this->assertOnboardingCompleted($viewer);

        $periodDate = $this->period->periodKey();

        return new AiMatchListMetaResource([
            'period_id' => $periodDate,
            'expires_at' => $this->period->expiresAt()->toIso8601String(),
            'refresh_in_seconds' => $this->period->refreshInSeconds(),
            'list_size' => $this->listSize(),
            'first_period_free' => $this->isFirstPeriodFree($viewer, $periodDate),
        ]);
    }

    public function getListResponse(User $viewer): JsonResponse
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::AiMatch);

        $this->assertOnboardingCompleted($viewer);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementAiMatchListFetch();
        }

        $periodDate = $this->period->periodKey();
        $cached = $this->listCache->getList($viewer->id, $periodDate);
        if ($cached !== null) {
            return response()->json($cached);
        }

        $entries = $this->entriesForViewer($viewer, $periodDate);
        if ($entries->isNotEmpty()) {
            return response()->json($this->cacheListPayload($viewer, $periodDate, $entries));
        }

        if ($this->listCache->tryAcquireGeneratingLock($viewer->id, $periodDate)) {
            GenerateAiMatchListJob::dispatch($viewer->id, $periodDate);
        }

        return response()->json(
            (new AiMatchListAcceptedResource([
                'period_id' => $periodDate,
                'expires_at' => $this->period->expiresAt()->toIso8601String(),
                'status' => 'generating',
                'poll_after_ms' => $this->listCache->pollAfterMs(),
            ]))->resolve(),
            202,
        );
    }

    /**
     * Synchronously ensure today's list exists and warm the Redis payload cache.
     * Used by the daily reminder job and {@see GenerateAiMatchListJob}.
     *
     * @return Collection<int, AiMatchListEntry>
     */
    public function ensureTodayList(User $viewer, ?string $periodDate = null): Collection
    {
        $periodDate ??= $this->period->periodKey();
        $entries = $this->entriesForViewer($viewer, $periodDate);

        if ($entries->isEmpty()) {
            $this->generateList($viewer, $periodDate);
            $entries = $this->entriesForViewer($viewer, $periodDate);
        }

        $this->cacheListPayload($viewer, $periodDate, $entries);
        $this->listCache->clearGeneratingLock($viewer->id, $periodDate);

        return $entries;
    }

    /**
     * Materialize today's list for a viewer (job entrypoint). Always clears the
     * generating lock, even when generation fails, so the client can retry.
     */
    public function materializeTodayList(User $viewer, string $periodDate): void
    {
        try {
            $this->ensureTodayList($viewer, $periodDate);
            $response = $this->getListResponse($viewer);
            $payload = $response->getData(true);
            if (is_array($payload)) {
                \App\Events\Realtime\AiMatchListUpdatedBroadcast::dispatch($viewer->id, $payload);
            }
        } finally {
            $this->listCache->clearGeneratingLock($viewer->id, $periodDate);
        }
    }

    public function isFirstAiMatchPeriod(User $viewer): bool
    {
        return ! AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->exists();
    }

    public function isFirstPeriodFree(User $viewer, string $periodDate): bool
    {
        if ($this->isFirstAiMatchPeriod($viewer)) {
            return true;
        }

        $rankOne = AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->whereDate('period_date', $periodDate)
            ->where('rank', 1)
            ->first();

        return $rankOne?->photo_visible ?? false;
    }

    public function getProfile(User $viewer, User $candidate): PublicProfileResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::AiMatch);

        $this->assertOnboardingCompleted($viewer);

        $entry = $this->entryForCandidate($viewer, $candidate);
        if ($entry === null) {
            throw new BusinessRuleException(
                'This member is not on your AI Match list today.',
                ApiErrorCode::AiMatchCandidateNotFound,
            );
        }

        $candidate->load(['province', 'city', 'profilePhotos', 'ownTags']);

        $context = $this->isProfileFullyVisible($entry)
            ? PublicProfileContext::AiMatchUnlocked
            : PublicProfileContext::AiMatchList;

        return new PublicProfileResource(
            $candidate,
            $context,
            $entry,
            null,
            null,
            $this->likeStatus->hasLiked($viewer, $candidate),
        );
    }

    public function unlockProfile(User $viewer, User $candidate): AiMatchUnlockResultResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::AiMatch);

        $this->assertOnboardingCompleted($viewer);

        $entry = $this->entryForCandidate($viewer, $candidate);
        if ($entry === null) {
            throw new BusinessRuleException(
                'This member is not on your AI Match list today.',
                ApiErrorCode::AiMatchCandidateNotFound,
            );
        }

        if ($entry->unlocked_at !== null || $entry->photo_visible) {
            throw new BusinessRuleException(
                'This profile is already unlocked.',
                ApiErrorCode::AiMatchAlreadyUnlocked,
            );
        }

        DB::transaction(function () use ($entry): void {
            $entry->unlocked_at = now();
            $entry->save();
        });

        $periodDate = $this->period->periodKey();
        $this->listCache->forgetList($viewer->id, $periodDate);

        if ($this->metrics->enabled()) {
            $this->metrics->incrementAiMatchUnlock();
        }

        $entry->refresh()->load(['candidate.province', 'candidate.city', 'candidate.profilePhotos', 'candidate.ownTags']);

        return new AiMatchUnlockResultResource([
            'entry' => $entry,
            'profile' => new PublicProfileResource(
                $entry->candidate,
                PublicProfileContext::AiMatchUnlocked,
                $entry,
                null,
                null,
                $this->likeStatus->hasLiked($viewer, $entry->candidate),
            ),
        ]);
    }

    public function isLockedForViewer(User $viewer, User $target): bool
    {
        $entry = $this->entryForCandidate($viewer, $target);

        return $entry !== null
            && $entry->unlocked_at === null
            && ! $entry->photo_visible;
    }

    public function unlockIfLockedWithoutCharge(User $viewer, User $candidate): bool
    {
        $entry = $this->entryForCandidate($viewer, $candidate);
        if ($entry === null || $entry->isUnlocked()) {
            return false;
        }

        $entry->unlocked_at = now();
        $entry->save();

        $this->listCache->forgetList($viewer->id, $this->period->periodKey());

        return true;
    }

    public function unlockActiveChatPartners(User $a, User $b): void
    {
        $this->unlockIfLockedWithoutCharge($a, $b);
        $this->unlockIfLockedWithoutCharge($b, $a);
    }

    /** @return list<int> */
    public function candidateIdsForViewer(User $viewer): array
    {
        if (! $viewer->onboarding_completed) {
            return [];
        }

        return AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->whereDate('period_date', $this->period->periodKey())
            ->pluck('candidate_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    public function entryForCandidate(User $viewer, User $candidate): ?AiMatchListEntry
    {
        return AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->where('candidate_id', $candidate->id)
            ->whereDate('period_date', $this->period->periodKey())
            ->first();
    }

    /**
     * @param  Collection<int, AiMatchListEntry>  $entries
     * @return array<string, mixed>
     */
    private function cacheListPayload(User $viewer, string $periodDate, Collection $entries): array
    {
        $payload = (new AiMatchListResource([
            'period_id' => $periodDate,
            'expires_at' => $this->period->expiresAt()->toIso8601String(),
            'entries' => $entries,
            'first_period_free' => $this->isFirstPeriodFree($viewer, $periodDate),
        ]))->resolve(request());

        /** @var array<string, mixed> $payload */
        $payload = json_decode(json_encode($payload, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR);

        $this->listCache->putList($viewer->id, $periodDate, $payload);

        return $payload;
    }

    private function generateList(User $viewer, string $periodDate): void
    {
        DB::transaction(function () use ($viewer, $periodDate): void {
            if ($this->entriesForViewer($viewer, $periodDate, applyActiveChatFilter: false)->isNotEmpty()) {
                return;
            }

            $limit = $this->listSize();
            $activeChatIds = $this->activeDirectChat->partnerIdsFor($viewer);
            $cooldownIds = $this->cooldownCandidateIds($viewer);
            $excludeIds = array_values(array_unique(array_merge(
                $this->excludeIds($viewer),
                $cooldownIds,
                $activeChatIds,
            )));

            $candidates = $this->matchScore->topCandidatesForAiMatch($viewer, $limit, $excludeIds);

            if ($candidates->count() < $limit && $activeChatIds !== []) {
                $alreadyPicked = $candidates
                    ->map(static fn (array $row): int => (int) $row['user']->id)
                    ->all();
                $backfillPool = array_values(array_diff($activeChatIds, $alreadyPicked));

                if ($backfillPool !== []) {
                    $needed = $limit - $candidates->count();
                    $backfillExclude = array_values(array_unique(array_merge(
                        $this->excludeIds($viewer),
                        $cooldownIds,
                        $alreadyPicked,
                    )));

                    $backfill = $this->matchScore->topCandidatesForAiMatch(
                        $viewer,
                        $needed,
                        $backfillExclude,
                        $backfillPool,
                    );

                    $candidates = $candidates->merge($backfill);
                }
            }

            $firstPeriod = $this->isFirstAiMatchPeriod($viewer);
            $activeChatLookup = array_flip($activeChatIds);
            $rank = 1;

            foreach ($candidates as $row) {
                $candidateId = (int) $row['user']->id;
                $isBackfill = isset($activeChatLookup[$candidateId]);

                AiMatchListEntry::query()->create([
                    'viewer_id' => $viewer->id,
                    'period_date' => $periodDate,
                    'candidate_id' => $candidateId,
                    'rank' => $rank,
                    'match_score' => $row['score'],
                    'photo_visible' => ! $isBackfill && $firstPeriod && $rank === self::FREE_PHOTO_RANK,
                    'unlocked_at' => $isBackfill ? now() : null,
                    'active_chat_backfill' => $isBackfill,
                ]);
                $rank++;
            }
        });
    }

    /** @return Collection<int, AiMatchListEntry> */
    private function entriesForViewer(User $viewer, string $periodDate, bool $applyActiveChatFilter = true): Collection
    {
        $entries = AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->whereDate('period_date', $periodDate)
            ->with(['candidate.province', 'candidate.city', 'candidate.profilePhotos', 'candidate.ownTags'])
            ->orderBy('rank')
            ->get();

        if (! $applyActiveChatFilter) {
            return $entries;
        }

        return $this->filterEntriesForActiveChats($viewer, $entries);
    }

    /** @param  Collection<int, AiMatchListEntry>  $entries */
    private function filterEntriesForActiveChats(User $viewer, Collection $entries): Collection
    {
        $activeChatIds = array_flip($this->activeDirectChat->partnerIdsFor($viewer));

        if ($activeChatIds === []) {
            return $entries;
        }

        return $entries
            ->filter(function (AiMatchListEntry $entry) use ($activeChatIds): bool {
                if (! isset($activeChatIds[$entry->candidate_id])) {
                    return true;
                }

                return $entry->active_chat_backfill;
            })
            ->values();
    }

    /** @return list<int> */
    private function excludeIds(User $viewer): array
    {
        $blocked = $this->blocks->blockedUserIdsFor($viewer);
        $pendingRequests = $this->blocks->usersWithPendingDirectRequestTo($viewer);

        return array_values(array_unique(array_merge(
            [$viewer->id],
            $blocked,
            $pendingRequests,
        )));
    }

    /**
     * Candidates the viewer unlocked within the AI Match cooldown window.
     * One-way: only excludes for this viewer. N=0 disables.
     *
     * @return list<int>
     */
    private function cooldownCandidateIds(User $viewer): array
    {
        $days = $this->settings->getInt(ProductSettingKey::AiMatchCooldownDays, 7);
        if ($days <= 0) {
            return [];
        }

        return AiMatchListEntry::query()
            ->where('viewer_id', $viewer->id)
            ->whereNotNull('unlocked_at')
            ->where('unlocked_at', '>=', now()->subDays($days))
            ->distinct()
            ->pluck('candidate_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function isProfileFullyVisible(AiMatchListEntry $entry): bool
    {
        return $entry->unlocked_at !== null || $entry->photo_visible;
    }

    private function listSize(): int
    {
        return max(1, $this->settings->getInt(ProductSettingKey::AiMatchListSize, 5));
    }

    private function assertOnboardingCompleted(User $viewer): void
    {
        if (! $viewer->onboarding_completed) {
            throw new BusinessRuleException(
                'Complete onboarding before using AI Match.',
                ApiErrorCode::MatchingOnboardingRequired,
            );
        }

        $this->primaryFaceGate->assertReady($viewer);
    }
}
