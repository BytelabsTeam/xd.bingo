<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AccountStatus;
use App\Enums\Gender;
use App\Models\OnboardingMatchPreviewImpression;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Picks diversified random sample profiles for the onboarding match-preview step.
 *
 * No tag scoring — Desired tags are extracted after this step. Selection prefers
 * inverse-frequency weighting (fewer recent global impressions → higher chance),
 * reserves one slot for the seeker's city when possible, then fills the rest from
 * the global eligible pool.
 */
class OnboardingMatchPreviewCandidateSelector
{
    public const AGE_MIN = 16;

    public const AGE_MAX = 80;

    public const IMPRESSION_WINDOW_DAYS = 7;

    /**
     * @return Collection<int, User>
     */
    public function select(User $seeker, int $limit): Collection
    {
        if ($limit <= 0) {
            return collect();
        }

        $pickedIds = [];

        if ($seeker->city_id !== null) {
            $cityId = $this->weightedSampleIds($seeker, 1, $pickedIds, (int) $seeker->city_id);
            $pickedIds = array_merge($pickedIds, $cityId);
        }

        $remaining = $limit - count($pickedIds);
        if ($remaining > 0) {
            $globalIds = $this->weightedSampleIds($seeker, $remaining, $pickedIds, null);
            $pickedIds = array_merge($pickedIds, $globalIds);
        }

        if ($pickedIds === []) {
            return collect();
        }

        $users = User::query()
            ->whereIn('id', $pickedIds)
            ->with(['profilePhotos', 'province'])
            ->get()
            ->keyBy('id');

        $ordered = collect($pickedIds)
            ->map(static fn (int $id): ?User => $users->get($id))
            ->filter()
            ->values();

        return $ordered->shuffle()->values();
    }

    /**
     * @param  list<int>  $candidateUserIds
     */
    public function recordImpressions(User $viewer, array $candidateUserIds): void
    {
        $now = now();
        $rows = [];
        foreach (array_values(array_unique($candidateUserIds)) as $candidateId) {
            $candidateId = (int) $candidateId;
            if ($candidateId <= 0 || $candidateId === (int) $viewer->id) {
                continue;
            }
            $rows[] = [
                'candidate_user_id' => $candidateId,
                'viewer_user_id' => $viewer->id,
                'created_at' => $now,
            ];
        }

        if ($rows === []) {
            return;
        }

        OnboardingMatchPreviewImpression::query()->insert($rows);
    }

    /**
     * @param  list<int>  $excludeIds
     * @return list<int>
     */
    private function weightedSampleIds(
        User $seeker,
        int $limit,
        array $excludeIds,
        ?int $cityId,
    ): array {
        if ($limit <= 0) {
            return [];
        }

        $ids = $this->eligibleIds($seeker, $excludeIds, $cityId);
        if ($ids === []) {
            return [];
        }

        $counts = $this->recentImpressionCounts($ids);
        $picked = [];

        for ($i = 0; $i < $limit && $ids !== []; $i++) {
            $id = $this->pickWeighted($ids, $counts);
            if ($id === null) {
                break;
            }
            $picked[] = $id;
            $ids = array_values(array_filter($ids, static fn (int $candidateId): bool => $candidateId !== $id));
        }

        return $picked;
    }

    /**
     * @param  list<int>  $excludeIds
     * @return list<int>
     */
    private function eligibleIds(User $seeker, array $excludeIds, ?int $cityId): array
    {
        $query = $this->eligibleBaseQuery($seeker);

        if ($excludeIds !== []) {
            $query->whereNotIn('users.id', $excludeIds);
        }

        if ($cityId !== null) {
            $query->where('users.city_id', $cityId);
        }

        return $query
            ->orderBy('users.id')
            ->pluck('users.id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    private function eligibleBaseQuery(User $seeker): Builder
    {
        $query = User::query()
            ->where('users.onboarding_completed', true)
            ->where('users.has_face_in_profile', true)
            ->where('users.is_admin', false)
            ->where('users.account_status', AccountStatus::Active->value)
            ->where('users.id', '!=', $seeker->id)
            ->whereExists(function ($photoQuery): void {
                $photoQuery->select(DB::raw(1))
                    ->from('user_profile_photos')
                    ->whereColumn('user_profile_photos.user_id', 'users.id')
                    ->where('user_profile_photos.is_primary', true)
                    ->where('user_profile_photos.face_detected', true);
            });

        $this->applyAgeBounds($query);
        Gender::applyExcludeSameGender($query, $seeker->gender, 'users.gender');

        return $query;
    }

    private function applyAgeBounds(Builder $query): void
    {
        $query->whereNotNull('users.birth_date');

        $maxBirthDate = now()->subYears(self::AGE_MIN)->endOfDay();
        $query->where('users.birth_date', '<=', $maxBirthDate);

        $minBirthDate = now()->subYears(self::AGE_MAX + 1)->addDay()->startOfDay();
        $query->where('users.birth_date', '>=', $minBirthDate);
    }

    /**
     * @param  list<int>  $candidateIds
     * @return array<int, int> candidate_user_id => recent impression count
     */
    private function recentImpressionCounts(array $candidateIds): array
    {
        if ($candidateIds === []) {
            return [];
        }

        $since = now()->subDays(self::IMPRESSION_WINDOW_DAYS);

        $rows = OnboardingMatchPreviewImpression::query()
            ->selectRaw('candidate_user_id, COUNT(*) as impression_count')
            ->whereIn('candidate_user_id', $candidateIds)
            ->where('created_at', '>=', $since)
            ->groupBy('candidate_user_id')
            ->pluck('impression_count', 'candidate_user_id');

        $counts = [];
        foreach ($candidateIds as $id) {
            $counts[$id] = (int) ($rows[$id] ?? 0);
        }

        return $counts;
    }

    /**
     * Inverse-frequency weighted pick: weight = 1 / (1 + recent_count).
     *
     * @param  list<int>  $ids
     * @param  array<int, int>  $counts
     */
    private function pickWeighted(array $ids, array $counts): ?int
    {
        if ($ids === []) {
            return null;
        }

        $weights = [];
        $total = 0.0;
        foreach ($ids as $id) {
            $weight = 1.0 / (1.0 + (float) ($counts[$id] ?? 0));
            $weights[$id] = $weight;
            $total += $weight;
        }

        if ($total <= 0.0) {
            return $ids[array_rand($ids)];
        }

        $target = (mt_rand() / mt_getrandmax()) * $total;
        $cursor = 0.0;
        foreach ($weights as $id => $weight) {
            $cursor += $weight;
            if ($target <= $cursor) {
                return (int) $id;
            }
        }

        return (int) array_key_last($weights);
    }
}
