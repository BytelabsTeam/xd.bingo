<?php

namespace App\Services\OwnTags;

use App\Enums\Gender;
use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Exceptions\BusinessRuleException;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\User;
use App\Support\ApiErrorCode;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class OwnTagAssignmentService
{
    /**
     * Global selection cap — null means unlimited.
     * Appearance facets are limited only by own_tag_groups rules.
     */
    public function maxPerUser(): ?int
    {
        return null;
    }

    /**
     * Partner gender used for Desired Appearance group visibility
     * (opposite of the member's gender; null for Other).
     */
    public function partnerGenderFor(User $user): ?Gender
    {
        return $user->gender?->oppositeForPartnerAppearance();
    }

    /**
     * Replace all collectable Self assignments for the member.
     * Every id in the final list is stamped UserOwn. Omitted Self collectables
     * (including former AI Self) are deleted. Does not touch Desired or Behavior.
     *
     * @param  list<int>  $ownTagIds
     */
    public function syncForUser(User $user, array $ownTagIds): void
    {
        $ownTags = $this->loadActiveOwnTags($ownTagIds, ApiErrorCode::ProfileOwnTagsInvalid);

        $this->assertGroupedAppearanceTags($ownTags, ApiErrorCode::ProfileOwnTagsInvalid);
        $this->assertGroupSelectionRules($user->gender, $ownTags);

        DB::transaction(function () use ($user, $ownTags): void {
            $this->replaceCollectableAssignments(
                $user,
                TagAssignmentType::Self,
                $ownTags,
            );
        });
    }

    /**
     * Replace all collectable Desired (partner-preference) assignments.
     * Every id in the final list is stamped UserOwn. Omitted Desired collectables
     * (including former AI Desired) are deleted. Does not touch Self or Behavior.
     * Appearance groups use partner-gender visibility with min=0 / max=option count.
     *
     * @param  list<int>  $desiredTagIds
     */
    public function syncDesiredForUser(User $user, array $desiredTagIds): void
    {
        $ownTags = $this->loadActiveOwnTags($desiredTagIds, ApiErrorCode::ProfileDesiredTagsInvalid);

        foreach ($ownTags as $ownTag) {
            if ($ownTag->type === TagType::Behavior || ! in_array($ownTag->type, TagType::collectableCases(), true)) {
                throw new BusinessRuleException(
                    'One or more desired tags are invalid or inactive.',
                    ApiErrorCode::ProfileDesiredTagsInvalid,
                );
            }
        }

        $this->assertGroupedAppearanceTags($ownTags, ApiErrorCode::ProfileDesiredTagsInvalid);
        $this->assertDesiredGroupSelectionRules($this->partnerGenderFor($user), $ownTags);

        DB::transaction(function () use ($user, $ownTags): void {
            $this->replaceCollectableAssignments(
                $user,
                TagAssignmentType::Desired,
                $ownTags,
            );
        });
    }

    /**
     * Replace only Appearance Self assignments (onboarding Appearance step).
     * Soft/AI Self collectables of other types are preserved.
     *
     * @param  list<int>  $ownTagIds
     */
    public function syncAppearanceForUser(User $user, array $ownTagIds): void
    {
        $ownTags = $this->loadActiveOwnTags($ownTagIds, ApiErrorCode::ProfileOwnTagsInvalid);

        foreach ($ownTags as $ownTag) {
            if ($ownTag->type !== TagType::Appearance) {
                throw new BusinessRuleException(
                    'One or more own tags are invalid or inactive.',
                    ApiErrorCode::ProfileOwnTagsInvalid,
                );
            }
        }

        $this->assertGroupedAppearanceTags($ownTags, ApiErrorCode::ProfileOwnTagsInvalid);
        $this->assertGroupSelectionRules($user->gender, $ownTags);

        DB::transaction(function () use ($user, $ownTags): void {
            $nextIds = $ownTags->pluck('id')->map(fn ($id): int => (int) $id)->all();

            $currentAppearanceIds = DB::table('tag_user')
                ->join('tags', 'tags.id', '=', 'tag_user.tag_id')
                ->where('tag_user.user_id', $user->id)
                ->where('tag_user.assignment_type', TagAssignmentType::Self->value)
                ->where('tags.type', TagType::Appearance->value)
                ->pluck('tag_user.tag_id')
                ->map(fn ($id): int => (int) $id)
                ->all();

            $removeIds = array_values(array_diff($currentAppearanceIds, $nextIds));
            if ($removeIds !== []) {
                DB::table('tag_user')
                    ->where('user_id', $user->id)
                    ->where('assignment_type', TagAssignmentType::Self->value)
                    ->whereIn('tag_id', $removeIds)
                    ->delete();
            }

            foreach ($ownTags as $ownTag) {
                $this->upsertUserOwn($user, $ownTag, TagAssignmentType::Self);
            }
        });
    }

    /**
     * @param  list<int>  $ownTagIds
     * @return Collection<int, OwnTag>
     */
    private function loadActiveOwnTags(array $ownTagIds, ApiErrorCode $invalidCode): Collection
    {
        $ownTagIds = array_values(array_unique(array_map('intval', $ownTagIds)));

        if ($ownTagIds === []) {
            return collect();
        }

        $ownTags = OwnTag::query()
            ->with('group')
            ->whereIn('id', $ownTagIds)
            ->where('is_active', true)
            ->get();

        if ($ownTags->count() !== count($ownTagIds)) {
            throw new BusinessRuleException(
                'One or more own tags are invalid or inactive.',
                $invalidCode,
            );
        }

        return $ownTags;
    }

    /** @return list<string> */
    private function collectableTypeValues(): array
    {
        return array_map(
            static fn (TagType $type): string => $type->value,
            TagType::collectableCases(),
        );
    }

    /**
     * @param  Collection<int, OwnTag>  $ownTags
     */
    private function replaceCollectableAssignments(
        User $user,
        TagAssignmentType $assignment,
        Collection $ownTags,
    ): void {
        $nextIds = $ownTags->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $collectable = $this->collectableTypeValues();

        $currentIds = DB::table('tag_user')
            ->join('tags', 'tags.id', '=', 'tag_user.tag_id')
            ->where('tag_user.user_id', $user->id)
            ->where('tag_user.assignment_type', $assignment->value)
            ->whereIn('tags.type', $collectable)
            ->pluck('tag_user.tag_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $removeIds = array_values(array_diff($currentIds, $nextIds));
        if ($removeIds !== []) {
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('assignment_type', $assignment->value)
                ->whereIn('tag_id', $removeIds)
                ->delete();
        }

        foreach ($ownTags as $ownTag) {
            $this->upsertUserOwn($user, $ownTag, $assignment);
        }
    }

    /** @param  Collection<int, OwnTag>  $ownTags */
    private function assertGroupedAppearanceTags(Collection $ownTags, ApiErrorCode $invalidCode): void
    {
        foreach ($ownTags as $ownTag) {
            if ($ownTag->type === TagType::Appearance && $ownTag->group_id === null) {
                throw new BusinessRuleException(
                    'One or more own tags are invalid or inactive.',
                    $invalidCode,
                );
            }
        }
    }

    /** @param  Collection<int, OwnTag>  $ownTags */
    private function assertGroupSelectionRules(?Gender $gender, Collection $ownTags): void
    {
        $groups = OwnTagGroup::query()
            ->where('category', TagType::Appearance)
            ->where('is_required', true)
            ->orderBy('sort_order')
            ->get();

        $selectedByGroup = $ownTags
            ->filter(static fn (OwnTag $tag): bool => $tag->group_id !== null)
            ->groupBy(static fn (OwnTag $tag): int => (int) $tag->group_id);

        foreach ($groups as $group) {
            if (! $group->isVisibleTo($gender)) {
                continue;
            }

            $count = $selectedByGroup->get($group->id, collect())->count();

            if ($count < $group->min_selections || $count > $group->max_selections) {
                throw new BusinessRuleException(
                    "Own-tag group \"{$group->slug}\" requires between {$group->min_selections} and {$group->max_selections} selections.",
                    ApiErrorCode::ProfileOwnTagsGroupInvalid,
                    [
                        'group' => $group->slug,
                        'min' => $group->min_selections,
                        'max' => $group->max_selections,
                        'selected' => $count,
                    ],
                );
            }
        }

        foreach ($ownTags as $ownTag) {
            $group = $ownTag->group;
            if ($group === null) {
                continue;
            }

            if (! $group->isVisibleTo($gender)) {
                throw new BusinessRuleException(
                    "Own-tag group \"{$group->slug}\" is not available for this profile.",
                    ApiErrorCode::ProfileOwnTagsGroupInvalid,
                    [
                        'group' => $group->slug,
                        'min' => $group->min_selections,
                        'max' => $group->max_selections,
                        'selected' => $selectedByGroup->get($group->id, collect())->count(),
                    ],
                );
            }
        }
    }

    /**
     * Desired Appearance: optional multi-select per group (min 0, max = active options),
     * filtered by partner gender visibility.
     *
     * @param  Collection<int, OwnTag>  $ownTags
     */
    private function assertDesiredGroupSelectionRules(?Gender $partnerGender, Collection $ownTags): void
    {
        $groups = OwnTagGroup::query()
            ->where('category', TagType::Appearance)
            ->withCount(['ownTags as active_options_count' => static function ($q): void {
                $q->where('is_active', true);
            }])
            ->orderBy('sort_order')
            ->get()
            ->keyBy('id');

        $selectedByGroup = $ownTags
            ->filter(static fn (OwnTag $tag): bool => $tag->type === TagType::Appearance && $tag->group_id !== null)
            ->groupBy(static fn (OwnTag $tag): int => (int) $tag->group_id);

        foreach ($selectedByGroup as $groupId => $selected) {
            /** @var OwnTagGroup|null $group */
            $group = $groups->get((int) $groupId);
            if ($group === null) {
                throw new BusinessRuleException(
                    'One or more desired tags are invalid or inactive.',
                    ApiErrorCode::ProfileDesiredTagsInvalid,
                );
            }

            if (! $group->isVisibleTo($partnerGender)) {
                throw new BusinessRuleException(
                    "Desired-tag group \"{$group->slug}\" is not available for partner preferences.",
                    ApiErrorCode::ProfileDesiredTagsGroupInvalid,
                    [
                        'group' => $group->slug,
                        'min' => 0,
                        'max' => (int) $group->active_options_count,
                        'selected' => $selected->count(),
                    ],
                );
            }

            $max = max(0, (int) $group->active_options_count);
            $count = $selected->count();
            if ($count > $max) {
                throw new BusinessRuleException(
                    "Desired-tag group \"{$group->slug}\" allows at most {$max} selections.",
                    ApiErrorCode::ProfileDesiredTagsGroupInvalid,
                    [
                        'group' => $group->slug,
                        'min' => 0,
                        'max' => $max,
                        'selected' => $count,
                    ],
                );
            }
        }
    }

    private function upsertUserOwn(User $user, OwnTag $ownTag, TagAssignmentType $assignment): void
    {
        $existing = DB::table('tag_user')
            ->where('user_id', $user->id)
            ->where('tag_id', $ownTag->id)
            ->where('assignment_type', $assignment->value)
            ->first();

        if ($existing === null) {
            $user->tags()->attach($ownTag->id, [
                'assignment_type' => $assignment->value,
                'source' => TagSource::UserOwn->value,
            ]);

            return;
        }

        if (($existing->source ?? null) !== TagSource::UserOwn->value) {
            DB::table('tag_user')
                ->where('user_id', $user->id)
                ->where('tag_id', $ownTag->id)
                ->where('assignment_type', $assignment->value)
                ->update([
                    'source' => TagSource::UserOwn->value,
                    'updated_at' => now(),
                ]);
        }
    }
}
