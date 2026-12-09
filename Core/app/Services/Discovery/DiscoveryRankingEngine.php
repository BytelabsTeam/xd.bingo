<?php

namespace App\Services\Discovery;

use App\DTO\Discovery\DiscoveryFiltersData;
use App\Enums\AccountStatus;
use App\Enums\ChatRequestStatus;
use App\Enums\Gender;
use App\Models\ChatSession;
use App\Models\DiscoveryImpression;
use App\Models\User;
use App\Models\UserProfilePhoto;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Discovery ranker: primary+face required, per-viewer seen hard-exclude,
 * newcomers first, then fewer Discovery impressions, then recency.
 * Location is not used in ordering. Seen faces stay excluded until the
 * unseen eligible pool is empty, then least-recently-seen underfill.
 */
final class DiscoveryRankingEngine
{
    /**
     * @param  list<int>  $excludeIds
     * @return Collection<int, User>
     */
    public function rankedCandidates(
        User $viewer,
        array $excludeIds,
        int $limit,
        int $impressionWindowDays = 7,
        ?DiscoveryFiltersData $filters = null,
    ): Collection {
        $limit = max(1, $limit);
        $filters ??= new DiscoveryFiltersData;
        $seenIds = $this->seenCandidateIds($viewer);

        $query = $this->baseQuery($viewer, array_values(array_unique(array_merge($excludeIds, $seenIds))));
        $this->applyDiscoveryFilters($query, $filters);
        $this->applyReceivedCountJoin($query);
        $this->applyPhotoJoin($query);
        $this->applyImpressionJoin($query, $impressionWindowDays);
        $this->applyOrderBy($query);
        $query->limit($limit);

        $fresh = $query->get();
        if ($fresh->isNotEmpty() || $seenIds === []) {
            return $fresh;
        }

        return $this->rankedFillFromSeen(
            $viewer,
            $seenIds,
            $excludeIds,
            $limit,
            $impressionWindowDays,
            $filters,
        );
    }

    /** @return list<int> */
    public function seenCandidateIds(User $viewer): array
    {
        return DiscoveryImpression::query()
            ->where('viewer_user_id', $viewer->id)
            ->distinct()
            ->pluck('candidate_user_id')
            ->map(static fn ($id): int => (int) $id)
            ->all();
    }

    /**
     * @param  list<int>  $fromIds
     * @param  list<int>  $excludeIds
     * @return Collection<int, User>
     */
    private function rankedFillFromSeen(
        User $viewer,
        array $fromIds,
        array $excludeIds,
        int $limit,
        int $impressionWindowDays,
        DiscoveryFiltersData $filters,
    ): Collection {
        $limit = max(0, $limit);
        $fromIds = array_values(array_unique(array_filter(
            array_map(static fn ($id): int => (int) $id, $fromIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($limit <= 0 || $fromIds === []) {
            return collect();
        }

        $query = $this->baseQuery($viewer, $excludeIds)
            ->whereIn('users.id', $fromIds);
        $this->applyDiscoveryFilters($query, $filters);
        $this->applyReceivedCountJoin($query);
        $this->applyPhotoJoin($query);
        $this->applyImpressionJoin($query, $impressionWindowDays);
        $this->applyViewerLastSeenJoin($query, $viewer);
        $query->orderByRaw('viewer_seen.last_seen_at ASC');
        $this->applyOrderBy($query);
        $query->limit($limit);

        return $query->get();
    }

    /**
     * @param  list<int>  $excludeIds
     */
    private function baseQuery(User $viewer, array $excludeIds): Builder
    {
        return User::query()
            ->select('users.*')
            ->where('users.onboarding_completed', true)
            ->where('users.account_status', AccountStatus::Active)
            ->where('users.is_admin', false)
            ->where('users.profile_hidden', false)
            ->where('users.break_enabled', false)
            ->when(
                $excludeIds !== [],
                fn (Builder $q) => $q->whereNotIn('users.id', $excludeIds),
            )
            ->tap(fn (Builder $q) => Gender::applyExcludeSameGender($q, $viewer->gender, 'users.gender'));
    }

    public function applyDiscoveryFilters(Builder $query, DiscoveryFiltersData $filters): void
    {
        if ($filters->isEmpty()) {
            return;
        }

        if ($filters->hasAgeFilter()) {
            $query->whereNotNull('users.birth_date');

            $maxBirthDate = now()->subYears((int) $filters->ageMin)->endOfDay();
            $query->where('users.birth_date', '<=', $maxBirthDate);

            $minBirthDate = now()->subYears((int) $filters->ageMax + 1)->addDay()->startOfDay();
            $query->where('users.birth_date', '>=', $minBirthDate);
        }

        if ($filters->provinceId !== null) {
            $query->where('users.province_id', $filters->provinceId);
        }

        if ($filters->cityId !== null) {
            $query->where('users.city_id', $filters->cityId);
        }
    }

    public function applyPrimaryFaceConstraint(Builder $query): void
    {
        $query->whereExists(function ($sub): void {
            $sub->selectRaw('1')
                ->from('user_profile_photos')
                ->whereColumn('user_profile_photos.user_id', 'users.id')
                ->where('user_profile_photos.is_primary', true)
                ->where('user_profile_photos.face_detected', true)
                ->whereNull('user_profile_photos.deleted_at');
        });
    }

    private function applyReceivedCountJoin(Builder $query): void
    {
        $receivedSub = ChatSession::query()
            ->directRequests()
            ->whereIn('request_status', [ChatRequestStatus::Pending, ChatRequestStatus::Accepted])
            ->selectRaw('recipient_id, COUNT(*) as received_count')
            ->groupBy('recipient_id');

        $query
            ->selectRaw('COALESCE(received_counts.received_count, 0) as discovery_received_count')
            ->leftJoinSub($receivedSub, 'received_counts', 'received_counts.recipient_id', '=', 'users.id');
    }

    private function applyPhotoJoin(Builder $query): void
    {
        $photoOwners = UserProfilePhoto::query()
            ->select('user_id')
            ->where('is_primary', true)
            ->where('face_detected', true)
            ->groupBy('user_id');

        $query->leftJoinSub($photoOwners, 'discovery_photos', 'discovery_photos.user_id', '=', 'users.id');
        $query->whereNotNull('discovery_photos.user_id');
    }

    private function applyImpressionJoin(Builder $query, int $impressionWindowDays): void
    {
        $since = now()->subDays(max(1, $impressionWindowDays));
        $impressionSub = DiscoveryImpression::query()
            ->selectRaw('candidate_user_id, COUNT(*) as impression_count')
            ->where('created_at', '>=', $since)
            ->groupBy('candidate_user_id');

        $query
            ->selectRaw('COALESCE(discovery_impression_counts.impression_count, 0) as discovery_impression_count')
            ->leftJoinSub(
                $impressionSub,
                'discovery_impression_counts',
                'discovery_impression_counts.candidate_user_id',
                '=',
                'users.id',
            );
    }

    private function applyViewerLastSeenJoin(Builder $query, User $viewer): void
    {
        $lastSeen = DiscoveryImpression::query()
            ->selectRaw('candidate_user_id, MAX(created_at) as last_seen_at')
            ->where('viewer_user_id', $viewer->id)
            ->groupBy('candidate_user_id');

        $query->leftJoinSub(
            $lastSeen,
            'viewer_seen',
            'viewer_seen.candidate_user_id',
            '=',
            'users.id',
        );
    }

    private function applyOrderBy(Builder $query): void
    {
        $query->orderByRaw('CASE WHEN COALESCE(received_counts.received_count, 0) <= 0 THEN 0 ELSE 1 END ASC');
        $query->orderByRaw('COALESCE(discovery_impression_counts.impression_count, 0) ASC');
        $query->orderByRaw('CASE WHEN users.last_active_at IS NULL THEN 1 ELSE 0 END ASC');
        $query->orderByDesc('users.last_active_at');
        $query->orderBy('users.id');
    }
}
