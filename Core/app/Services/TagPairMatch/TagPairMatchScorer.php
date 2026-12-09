<?php

namespace App\Services\TagPairMatch;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Models\User;
use App\Services\Tags\TagAssignmentService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Mutual tag-pair scoring (equal-weight Desired↔Self both ways).
 * Distinct from {@see \App\Services\Matching\MatchScoreService} (70/30 blend).
 *
 * fitMe   = |seeker.Desired ∩ candidate.Self| / |seeker.Desired|
 * fitThem = |candidate.Desired ∩ seeker.Self| / |candidate.Desired|
 * mutual score   = round(100 * (fitMe + fitThem) / 2)  when both fits &gt; 0
 * one-way score  = round(100 * fitMe) when only fitMe &gt; 0 (fallback pool)
 *
 * {@see TagPairMatchService} prefers mutual ranks, then falls back to one-way,
 * and picks the winner uniformly from the top {@see TagPairMatchService::WINNER_POOL_SIZE}.
 */
class TagPairMatchScorer
{
    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
    ) {}

    /**
     * Score a candidate from the seeker's perspective, or null if not a mutual fit.
     */
    public function scoreBetween(User $seeker, User $candidate): ?int
    {
        $seekerDesired = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Desired);
        $candidateSelf = $this->tagAssignments->tagIdsForUser($candidate, TagAssignmentType::Self);
        $seekerSelf = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Self);
        $candidateDesired = $this->tagAssignments->tagIdsForUser($candidate, TagAssignmentType::Desired);

        return $this->score($seekerDesired, $candidateSelf, $seekerSelf, $candidateDesired);
    }

    /**
     * Rank candidates by score descending.
     *
     * @param  list<int>  $excludeIds
     * @return Collection<int, array{user: User, score: int}>
     */
    public function rankCandidates(
        User $seeker,
        int $limit,
        array $excludeIds = [],
        bool $mutualOnly = true,
    ): Collection {
        $seekerDesired = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Desired);
        $seekerSelf = $this->tagAssignments->tagIdsForUser($seeker, TagAssignmentType::Self);

        if ($seekerDesired === [] || $seekerSelf === []) {
            return collect();
        }

        $shortlistSize = max($limit * 8, 80);
        $candidateIds = $this->prerankedCandidateIds(
            $seeker,
            $seekerDesired,
            $shortlistSize,
            $excludeIds,
            requireCandidateDesired: $mutualOnly,
        );

        if ($candidateIds === []) {
            return collect();
        }

        $tagsByUser = $this->tagAssignments->tagIdsByUserIds([$seeker->id, ...$candidateIds]);
        $seekerTags = $tagsByUser[$seeker->id] ?? ['self' => [], 'desired' => []];

        $candidates = User::query()
            ->whereIn('id', $candidateIds)
            ->with(['profilePhotos' => static fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')])
            ->get()
            ->keyBy('id');

        $scored = collect();

        foreach ($candidateIds as $candidateId) {
            $candidate = $candidates->get($candidateId);
            if ($candidate === null) {
                continue;
            }

            $candidateTags = $tagsByUser[$candidateId] ?? ['self' => [], 'desired' => []];
            $score = $this->score(
                $seekerTags['desired'],
                $candidateTags['self'],
                $seekerTags['self'],
                $candidateTags['desired'],
                requireMutual: $mutualOnly,
            );

            if ($score === null) {
                continue;
            }

            $scored->push([
                'user' => $candidate,
                'score' => $score,
            ]);
        }

        return $scored
            ->sort(static function (array $a, array $b): int {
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
     * Eligible photo profiles that may not be mutual matches — used as reel fillers.
     *
     * @param  list<int>  $excludeIds
     * @return Collection<int, User>
     */
    public function fillerProfiles(User $seeker, int $limit, array $excludeIds = []): Collection
    {
        if ($limit <= 0) {
            return collect();
        }

        $query = User::query()
            ->where('onboarding_completed', true)
            ->where('account_status', AccountStatus::Active->value)
            ->where('id', '!=', $seeker->id)
            ->whereExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('user_profile_photos')
                    ->whereColumn('user_profile_photos.user_id', 'users.id')
                    ->where('user_profile_photos.is_primary', true)
                    ->where('user_profile_photos.face_detected', true);
            });

        Gender::applyExcludeSameGender($query, $seeker->gender, 'users.gender');

        if ($excludeIds !== []) {
            $query->whereNotIn('id', $excludeIds);
        }

        return $query
            ->with(['profilePhotos' => static fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order')])
            ->inRandomOrder()
            ->limit($limit)
            ->get();
    }

    /**
     * @param  list<int>  $seekerDesired
     * @param  list<int>  $candidateSelf
     * @param  list<int>  $seekerSelf
     * @param  list<int>  $candidateDesired
     */
    public function score(
        array $seekerDesired,
        array $candidateSelf,
        array $seekerSelf,
        array $candidateDesired,
        bool $requireMutual = true,
    ): ?int {
        if ($seekerDesired === []) {
            return null;
        }

        $fitMe = $this->overlapRatio($seekerDesired, $candidateSelf);
        if ($fitMe <= 0.0) {
            return null;
        }

        if ($requireMutual) {
            if ($candidateDesired === []) {
                return null;
            }

            $fitThem = $this->overlapRatio($candidateDesired, $seekerSelf);
            if ($fitThem <= 0.0) {
                return null;
            }

            return (int) round(100 * ($fitMe + $fitThem) / 2);
        }

        // One-way fallback: candidate matches what the seeker wants (fitMe only).
        return (int) round(100 * $fitMe);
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

    /**
     * @param  list<int>  $seekerDesired
     * @param  list<int>  $excludeIds
     * @return list<int>
     */
    private function prerankedCandidateIds(
        User $seeker,
        array $seekerDesired,
        int $shortlistSize,
        array $excludeIds,
        bool $requireCandidateDesired = true,
    ): array {
        $base = DB::table('tag_user')
            ->join('users', 'users.id', '=', 'tag_user.user_id')
            ->where('users.onboarding_completed', true)
            ->where('users.account_status', AccountStatus::Active->value)
            ->where('tag_user.user_id', '!=', $seeker->id)
            ->where('tag_user.assignment_type', TagAssignmentType::Self->value)
            ->whereIn('tag_user.tag_id', $seekerDesired)
            ->whereExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('user_profile_photos')
                    ->whereColumn('user_profile_photos.user_id', 'tag_user.user_id')
                    ->where('user_profile_photos.is_primary', true)
                    ->where('user_profile_photos.face_detected', true);
            });

        if ($requireCandidateDesired) {
            // Mutual-fit prerequisite: candidate must have at least one Desired tag.
            $base->whereExists(function ($query): void {
                $query->select(DB::raw(1))
                    ->from('tag_user as candidate_desired')
                    ->whereColumn('candidate_desired.user_id', 'tag_user.user_id')
                    ->where('candidate_desired.assignment_type', TagAssignmentType::Desired->value);
            });
        }

        Gender::applyExcludeSameGender($base, $seeker->gender, 'users.gender');

        if ($excludeIds !== []) {
            $base->whereNotIn('tag_user.user_id', $excludeIds);
        }

        return $base
            ->groupBy('tag_user.user_id')
            ->orderByRaw('COUNT(*) DESC')
            ->limit($shortlistSize)
            ->pluck('tag_user.user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }
}
