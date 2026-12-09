<?php

namespace App\Services\TagPairMatch;

use App\Contracts\Safety\BlockCheckerInterface;
use App\Enums\PlanFeatureKey;
use App\Enums\ProductFeature;
use App\Enums\ProductSettingKey;
use App\Enums\VerificationStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\TagPairMatchFindResource;
use App\Http\Resources\TagPairMatchMetaResource;
use App\Models\TagPairMatchRun;
use App\Models\User;
use App\Services\Features\FeatureGateService;
use App\Services\Plan\PlanGateService;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class TagPairMatchService
{
    /** Randomly choose the match from this many highest mutual-score candidates. */
    public const WINNER_POOL_SIZE = 5;

    public function __construct(
        private readonly TagPairMatchScorer $scorer,
        private readonly ProductSettingsService $settings,
        private readonly PlanGateService $planGate,
        private readonly BlockCheckerInterface $blocks,
        private readonly FeatureGateService $featureGate,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    public function getMeta(User $viewer): TagPairMatchMetaResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::TagPairMatch);
        $this->planGate->assertAccess($viewer, PlanFeatureKey::TagPairMatch);
        $this->assertOnboardingCompleted($viewer);

        return new TagPairMatchMetaResource([
            'reel_size' => $this->reelSize(),
            'enabled' => true,
            'quota_limit' => $this->planGate->quotaLimit($viewer, PlanFeatureKey::TagPairMatch),
            'remaining' => $this->planGate->remaining($viewer, PlanFeatureKey::TagPairMatch),
        ]);
    }

    public function find(User $viewer): TagPairMatchFindResource
    {
        $this->featureGate->assertFeature($viewer, ProductFeature::TagPairMatch);
        $this->assertOnboardingCompleted($viewer);

        $excludeIds = $this->excludeIds($viewer);
        $reelSize = $this->reelSize();

        $ranked = $this->scorer->rankCandidates($viewer, $reelSize, $excludeIds, mutualOnly: true);

        if ($ranked->isEmpty()) {
            // After mutual matches are exhausted (or none exist), fall back to one-way
            // fits: people who match what the seeker wants even if the reverse fit is 0.
            $ranked = $this->scorer->rankCandidates($viewer, $reelSize, $excludeIds, mutualOnly: false);
        }

        if ($ranked->isEmpty()) {
            throw new BusinessRuleException(
                'No tag pair match found.',
                ApiErrorCode::TagPairMatchNoneFound,
            );
        }

        /** @var array{user: User, score: int} $winnerRow */
        $winnerRow = $this->pickWinnerFromRanked($ranked);
        $winner = $winnerRow['user'];
        $score = $winnerRow['score'];

        $run = DB::transaction(function () use ($viewer, $winner, $score): TagPairMatchRun {
            $this->planGate->assertAndConsume($viewer, PlanFeatureKey::TagPairMatch);

            return TagPairMatchRun::query()->create([
                'seeker_id' => $viewer->id,
                'matched_user_id' => $winner->id,
                'score' => $score,
                'charged_coins' => 0,
            ]);
        });

        $reelUsers = $this->buildReel($viewer, $ranked, $winner, $excludeIds, $reelSize);
        $fresh = $viewer->fresh() ?? $viewer;

        return new TagPairMatchFindResource([
            'match' => $this->serializeCandidate($winner, $score, includeProfileTexts: true),
            'reel' => $reelUsers->map(fn (User $user): array => $this->serializeCandidate(
                $user,
                $user->id === $winner->id ? $score : null,
            ))->values()->all(),
            'run_id' => $run->id,
            'quota_limit' => $this->planGate->quotaLimit($fresh, PlanFeatureKey::TagPairMatch),
            'remaining' => $this->planGate->remaining($fresh, PlanFeatureKey::TagPairMatch),
        ]);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, array{user: User, score: int}>  $ranked
     * @param  list<int>  $excludeIds
     * @return \Illuminate\Support\Collection<int, User>
     */
    private function buildReel(
        User $viewer,
        $ranked,
        User $winner,
        array $excludeIds,
        int $reelSize,
    ) {
        $others = $ranked
            ->filter(static fn (array $row): bool => $row['user']->id !== $winner->id)
            ->map(static fn (array $row): User => $row['user'])
            ->values();

        $needed = max(0, $reelSize - 1 - $others->count());
        if ($needed > 0) {
            $already = array_values(array_unique(array_merge(
                $excludeIds,
                [$winner->id],
                $others->map(static fn (User $u): int => $u->id)->all(),
            )));
            $fillers = $this->scorer->fillerProfiles($viewer, $needed, $already);
            $others = $others->concat($fillers)->values();
        }

        $shuffled = $others->shuffle()->take(max(0, $reelSize - 1))->values();
        $shuffled->push($winner);

        return $shuffled;
    }

    /**
     * Among mutual-ranked candidates, pick uniformly at random from the top pool
     * so successive searches do not strictly walk down by score.
     *
     * @param  \Illuminate\Support\Collection<int, array{user: User, score: int}>  $ranked
     * @return array{user: User, score: int}
     */
    public function pickWinnerFromRanked($ranked): array
    {
        $pool = $ranked->take(self::WINNER_POOL_SIZE)->values();

        /** @var array{user: User, score: int} */
        return $pool->random();
    }

    /**
     * @return array{
     *     user_id: int,
     *     display_name: string|null,
     *     avatar_url: string|null,
     *     photo_url: string|null,
     *     gender: string|null,
     *     is_verified: bool,
     *     score: int|null,
     *     self_text?: string|null,
     *     desired_text?: string|null
     * }
     */
    private function serializeCandidate(User $user, ?int $score, bool $includeProfileTexts = false): array
    {
        $photo = null;
        if ($user->relationLoaded('profilePhotos')) {
            $photo = $user->profilePhotos->firstWhere('is_primary', true)
                ?? $user->profilePhotos->sortBy('sort_order')->first();
        } else {
            $photo = $user->profilePhotos()
                ->orderByDesc('is_primary')
                ->orderBy('sort_order')
                ->first();
        }

        $photoUrl = $photo !== null
            ? Storage::disk('public')->url($photo->storage_path)
            : null;

        $avatarUrl = $user->avatar_path
            ? Storage::disk('public')->url($user->avatar_path)
            : $photoUrl;

        $payload = [
            'user_id' => $user->id,
            'display_name' => $user->display_name,
            'avatar_url' => $avatarUrl,
            'photo_url' => $photoUrl ?? $avatarUrl,
            'gender' => $user->gender?->value,
            'is_verified' => $user->verification_status === VerificationStatus::Verified,
            'score' => $score,
        ];

        if ($includeProfileTexts) {
            $payload['self_text'] = $user->self_text;
            $payload['desired_text'] = $user->desired_text;
        }

        return $payload;
    }

    private function reelSize(): int
    {
        return max(1, min(50, $this->settings->getInt(ProductSettingKey::TagPairMatchReelSize, 30)));
    }

    /** @return list<int> */
    private function excludeIds(User $viewer): array
    {
        $blocked = $this->blocks->blockedUserIdsFor($viewer);
        $pendingRequests = $this->blocks->usersWithPendingDirectRequestTo($viewer);
        $previouslyMatched = TagPairMatchRun::query()
            ->where('seeker_id', $viewer->id)
            ->pluck('matched_user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();

        return array_values(array_unique(array_merge(
            [$viewer->id],
            $blocked,
            $pendingRequests,
            $previouslyMatched,
        )));
    }

    private function assertOnboardingCompleted(User $viewer): void
    {
        if (! $viewer->onboarding_completed) {
            throw new BusinessRuleException(
                'Complete onboarding before using Tag Pair Match.',
                ApiErrorCode::MatchingOnboardingRequired,
            );
        }

        $this->primaryFaceGate->assertReady($viewer);
    }
}
