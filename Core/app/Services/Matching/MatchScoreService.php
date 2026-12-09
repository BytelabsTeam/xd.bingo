<?php

namespace App\Services\Matching;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Models\User;
use App\Services\Tags\TagAssignmentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Reusable 0–100 tag-match scoring between two users. Used by AI Match
 * ({@see topCandidatesForAiMatch}) and (via {@see TagMatchService}) the
 * random-match flow.
 *
 * Primary signal: how many of the seeker's Desired tags the candidate carries as
 * Self tags. Secondary (reciprocal) signal: how many of the candidate's Desired
 * tags the seeker carries as Self tags. The two are blended so a high score means
 * "this candidate fits what I want, and I fit what they want".
 */
class MatchScoreService
{
    private const PRIMARY_WEIGHT = 0.7;

    private const RECIPROCAL_WEIGHT = 0.3;

    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
    ) {}

    /**
     * Score the candidate from the seeker's perspective, 0–100.
     */
    public function scoreBetween(User $seeker, User $candidate): int
    {
        $seekerDesired = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Desired);
        $candidateSelf = $this->tagAssignments->tagIdsForUser($candidate, TagAssignmentType::Self);

        $seekerSelf = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Self);
        $candidateDesired = $this->tagAssignments->tagIdsForUser($candidate, TagAssignmentType::Desired);

        return $this->score($seekerDesired, $candidateSelf, $seekerSelf, $candidateDesired);
    }

    /**
     * Top candidates for the AI Match daily list. Fills hard location buckets in
     * order: same city → same province → remote. Tag score ranks only within a
     * bucket. Supports excluding specific user IDs.
     *
     * @param  list<int>  $excludeIds
     * @param  list<int>|null  $includeOnlyIds
     * @return Collection<int, array{user: User, score: int}>
     */
    public function topCandidatesForAiMatch(
        User $seeker,
        int $limit = 5,
        array $excludeIds = [],
        ?array $includeOnlyIds = null,
    ): Collection {
        $seeker->loadMissing('province');
        $seekerDesired = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Desired);

        $buckets = [];
        if ($seeker->city_id !== null) {
            $buckets[] = 'city';
        }
        if ($seeker->province_id !== null) {
            $buckets[] = 'province';
        }
        $buckets[] = 'remote';

        $picked = collect();
        /** @var list<int> $pickedIds */
        $pickedIds = [];

        foreach ($buckets as $bucket) {
            $needed = $limit - $picked->count();
            if ($needed <= 0) {
                break;
            }

            $bucketExclude = array_values(array_unique(array_merge($excludeIds, $pickedIds)));
            $bucketRows = $this->candidatesForAiMatchBucket(
                $seeker,
                $seekerDesired,
                $needed,
                $bucketExclude,
                $includeOnlyIds,
                $bucket,
            );

            $picked = $picked->merge($bucketRows);
            $pickedIds = $picked
                ->map(static fn (array $row): int => (int) $row['user']->id)
                ->all();
        }

        return $picked->values();
    }

    /**
     * @param  list<int>  $seekerDesired
     * @param  list<int>  $excludeIds
     * @param  list<int>|null  $includeOnlyIds
     * @param  'city'|'province'|'remote'  $bucket
     * @return Collection<int, array{user: User, score: int}>
     */
    private function candidatesForAiMatchBucket(
        User $seeker,
        array $seekerDesired,
        int $limit,
        array $excludeIds,
        ?array $includeOnlyIds,
        string $bucket,
    ): Collection {
        $shortlistSize = max($limit * 5, 20);

        $candidateIds = $this->prerankedCandidateIdsForAiMatch(
            $seeker,
            $seekerDesired,
            $shortlistSize,
            $excludeIds,
            $includeOnlyIds,
            $bucket,
        );

        if ($candidateIds === [] && $seekerDesired !== []) {
            $candidateIds = $this->prerankedCandidateIdsForAiMatch(
                $seeker,
                [],
                $shortlistSize,
                $excludeIds,
                $includeOnlyIds,
                $bucket,
            );
        }

        if ($candidateIds === []) {
            return collect();
        }

        return $this->scoreAndRankByScore($seeker, $candidateIds, $limit);
    }

    /**
     * Score-only ranking (no location tier). Used inside a single AI Match geo bucket.
     *
     * @param  list<int>  $candidateIds
     * @return Collection<int, array{user: User, score: int}>
     */
    private function scoreAndRankByScore(User $seeker, array $candidateIds, int $limit): Collection
    {
        $seekerTags = $this->tagAssignments->tagIdsByUserIds([$seeker->id, ...$candidateIds]);
        $seekerSelf = $seekerTags[$seeker->id]['self'] ?? [];
        $seekerDesired = $seekerTags[$seeker->id]['desired'] ?? [];

        $candidates = User::query()
            ->whereIn('id', $candidateIds)
            ->with(['profilePhotos', 'province'])
            ->get();

        return $candidates
            ->map(function (User $candidate) use ($seekerSelf, $seekerDesired, $seekerTags): array {
                $candidateTags = $seekerTags[$candidate->id] ?? ['self' => [], 'desired' => []];

                return [
                    'user' => $candidate,
                    'score' => $this->score(
                        $seekerDesired,
                        $candidateTags['self'],
                        $seekerSelf,
                        $candidateTags['desired'],
                    ),
                ];
            })
            ->sort(function (array $a, array $b): int {
                $scoreCompare = $b['score'] <=> $a['score'];
                if ($scoreCompare !== 0) {
                    return $scoreCompare;
                }

                return $a['user']->id <=> $b['user']->id;
            })
            ->take($limit)
            ->values();
    }

    /**
     * @param  list<int>  $seekerDesired
     * @param  list<int>  $excludeIds
     * @param  list<int>|null  $includeOnlyIds
     * @param  'city'|'province'|'remote'  $locationBucket
     * @return list<int>
     */
    private function prerankedCandidateIdsForAiMatch(
        User $seeker,
        array $seekerDesired,
        int $shortlistSize,
        array $excludeIds,
        ?array $includeOnlyIds = null,
        string $locationBucket = 'remote',
    ): array {
        if ($includeOnlyIds !== null && $includeOnlyIds === []) {
            return [];
        }

        $seeker->loadMissing('province');

        $base = DB::table('tag_user')
            ->join('users', 'users.id', '=', 'tag_user.user_id')
            ->where('users.onboarding_completed', true)
            ->where('users.account_status', AccountStatus::Active->value)
            ->where('users.is_admin', false)
            ->where('users.profile_hidden', false)
            ->where('users.break_enabled', false)
            ->where('tag_user.user_id', '!=', $seeker->id)
            ->whereExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('user_profile_photos')
                    ->whereColumn('user_profile_photos.user_id', 'tag_user.user_id')
                    ->where('user_profile_photos.is_primary', true)
                    ->where('user_profile_photos.face_detected', true);
            });

        if ($excludeIds !== []) {
            $base->whereNotIn('tag_user.user_id', $excludeIds);
        }

        if ($includeOnlyIds !== null) {
            $base->whereIn('tag_user.user_id', $includeOnlyIds);
        }

        $this->applyAiMatchLocationBucket($base, $seeker, $locationBucket);

        Gender::applyExcludeSameGender($base, $seeker->gender, 'users.gender');

        if ($seekerDesired === []) {
            return $base->distinct()
                ->orderBy('tag_user.user_id')
                ->limit($shortlistSize)
                ->pluck('tag_user.user_id')
                ->map(static fn ($id): int => (int) $id)
                ->all();
        }

        return $base
            ->where('tag_user.assignment_type', TagAssignmentType::Self->value)
            ->whereIn('tag_user.tag_id', $seekerDesired)
            ->groupBy('tag_user.user_id')
            ->orderByRaw('COUNT(*) DESC')
            ->orderBy('tag_user.user_id')
            ->limit($shortlistSize)
            ->pluck('tag_user.user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     * @param  'city'|'province'|'remote'  $bucket
     */
    private function applyAiMatchLocationBucket($query, User $seeker, string $bucket): void
    {
        match ($bucket) {
            'city' => $query
                ->whereNotNull('users.city_id')
                ->where('users.city_id', $seeker->city_id),
            'province' => $query
                ->whereNotNull('users.province_id')
                ->where('users.province_id', $seeker->province_id)
                ->when(
                    $seeker->city_id !== null,
                    fn ($q) => $q->where(function ($inner) use ($seeker): void {
                        $inner->whereNull('users.city_id')
                            ->orWhere('users.city_id', '!=', $seeker->city_id);
                    }),
                ),
            'remote' => $query->when(
                $seeker->province_id !== null,
                fn ($q) => $q->where(function ($inner) use ($seeker): void {
                    $inner->whereNull('users.province_id')
                        ->orWhere('users.province_id', '!=', $seeker->province_id);
                }),
            ),
            default => null,
        };
    }

    /**
     * Overlap of `$have` against `$wanted` as a 0–100 percentage. Shared with
     * {@see TagMatchService} so both flows use identical overlap math.
     *
     * @param  list<int>  $wanted
     * @param  list<int>  $have
     */
    public function overlapPercent(array $wanted, array $have): int
    {
        return (int) round($this->overlapRatio($wanted, $have) * 100);
    }

    /**
     * @param  list<int>  $seekerDesired
     * @param  list<int>  $candidateSelf
     * @param  list<int>  $seekerSelf
     * @param  list<int>  $candidateDesired
     */
    private function score(array $seekerDesired, array $candidateSelf, array $seekerSelf, array $candidateDesired): int
    {
        $primary = $this->overlapRatio($seekerDesired, $candidateSelf);
        $reciprocal = $this->overlapRatio($candidateDesired, $seekerSelf);

        // When the seeker has no desired tags, lean entirely on the reciprocal term.
        if ($seekerDesired === []) {
            $blended = $reciprocal;
        } elseif ($candidateDesired === []) {
            $blended = $primary;
        } else {
            $blended = self::PRIMARY_WEIGHT * $primary + self::RECIPROCAL_WEIGHT * $reciprocal;
        }

        $score = (int) round($blended * 100);

        // A surfaced candidate always scores at least 1 so the UI never shows 0%.
        return max(1, min(100, $score));
    }

    /**
     * @param  list<int>  $wanted
     * @param  list<int>  $have
     */
    private function overlapRatio(array $wanted, array $have): float
    {
        if ($wanted === []) {
            return 0.0;
        }

        $matched = count(array_intersect($wanted, $have));

        return $matched / count($wanted);
    }
}
