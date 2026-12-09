<?php

namespace App\Services\Likes;

use App\Models\MemberLike;
use App\Models\User;

/**
 * Viewer outbound like flags without pulling the full LikeService graph
 * (avoids DI cycles with AiMatch / DirectMessageSessionResolver).
 */
final class ViewerLikeStatusResolver
{
    public function hasLiked(User $viewer, User $target): bool
    {
        return MemberLike::query()
            ->where('liker_id', $viewer->id)
            ->where('liked_id', $target->id)
            ->exists();
    }

    /**
     * @param  list<int>  $targetIds
     * @return array<int, bool>
     */
    public function likedMap(User $viewer, array $targetIds): array
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $targetIds),
            fn (int $id): bool => $id > 0,
        )));

        if ($ids === []) {
            return [];
        }

        $likedIds = MemberLike::query()
            ->where('liker_id', $viewer->id)
            ->whereIn('liked_id', $ids)
            ->pluck('liked_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $likedSet = array_fill_keys($likedIds, true);

        $map = [];
        foreach ($ids as $id) {
            $map[$id] = isset($likedSet[$id]);
        }

        return $map;
    }
}
