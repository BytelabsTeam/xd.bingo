<?php

namespace App\Services\Matching;

use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Models\User;
use App\Services\Settings\ProductSettingsService;
use App\Services\Tags\TagAssignmentService;

class TagMatchService
{
    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
        private readonly ProductSettingsService $settings,
        private readonly MatchScoreService $matchScore,
    ) {}

    /** @param  list<int>  $desiredTagIds */
    public function partnerMatchesDesired(User $seeker, User $partner, array $desiredTagIds): bool
    {
        if ($desiredTagIds === []) {
            return true;
        }

        $partnerSelfIds = $this->tagAssignments->tagIdsForUser($partner, TagAssignmentType::Self);
        $requiredPercent = $this->settings->getInt(ProductSettingKey::RandomMatchTagOverlapPercent, 80);

        return $this->matchScore->overlapPercent($desiredTagIds, $partnerSelfIds) >= $requiredPercent;
    }
}
