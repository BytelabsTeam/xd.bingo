<?php

namespace App\Http\Resources;

use App\Enums\PublicProfileContext;
use App\Models\AiMatchListEntry;
use App\Models\User;
use App\Services\Likes\ViewerLikeStatusResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;

class AiMatchListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Collection<int, AiMatchListEntry> $entries */
        $entries = $this->resource['entries'];

        $viewer = $request->user();
        $candidateIds = $entries
            ->map(fn (AiMatchListEntry $entry): int => (int) $entry->candidate_id)
            ->all();
        $likedMap = $viewer instanceof User
            ? app(ViewerLikeStatusResolver::class)->likedMap($viewer, $candidateIds)
            : [];

        return [
            'period_id' => $this->resource['period_id'],
            'expires_at' => $this->resource['expires_at'],
            'first_period_free' => (bool) ($this->resource['first_period_free'] ?? false),
            'items' => $entries->map(function (AiMatchListEntry $entry) use ($request, $likedMap): array {
                $context = $entry->isUnlocked()
                    ? PublicProfileContext::AiMatchUnlocked
                    : PublicProfileContext::AiMatchList;

                return (new PublicProfileResource(
                    $entry->candidate,
                    $context,
                    $entry,
                    null,
                    null,
                    $likedMap[(int) $entry->candidate_id] ?? false,
                ))->resolve($request);
            })->values()->all(),
        ];
    }
}
