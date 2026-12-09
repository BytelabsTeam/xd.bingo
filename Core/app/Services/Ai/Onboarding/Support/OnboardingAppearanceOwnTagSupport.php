<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Enums\Gender;
use App\Enums\TagType;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Shared Appearance own-tag completeness checks for the deterministic onboarding step.
 */
final class OnboardingAppearanceOwnTagSupport
{
    public function profileAppearanceComplete(User $user): bool
    {
        $groups = $this->visibleGroups($user->gender);
        if ($groups->isEmpty()) {
            return true;
        }

        $user->loadMissing('ownTags.group');
        $selectedByGroup = $user->ownTags
            ->filter(static fn (OwnTag $tag): bool => $tag->group_id !== null
                && $tag->category === TagType::Appearance)
            ->groupBy(static fn (OwnTag $tag): int => (int) $tag->group_id);

        foreach ($groups as $group) {
            if (! $group->is_required) {
                continue;
            }

            $count = $selectedByGroup->get($group->id, collect())->count();
            if ($count < $group->min_selections || $count > $group->max_selections) {
                return false;
            }
        }

        return true;
    }

    /** @return Collection<int, OwnTagGroup> */
    public function visibleGroups(?Gender $gender): Collection
    {
        return OwnTagGroup::query()
            ->where('category', TagType::Appearance)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (OwnTagGroup $group): bool => $group->isVisibleTo($gender))
            ->values();
    }
}
