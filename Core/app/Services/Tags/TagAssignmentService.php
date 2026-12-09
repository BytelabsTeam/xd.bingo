<?php

namespace App\Services\Tags;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Services\Profile\ProfileResponseCache;
use App\Services\Profile\ProfileService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class TagAssignmentService
{
    public function __construct(
        private readonly TagResolutionService $tagResolution,
    ) {}

    /**
     * @param  list<array{tag_id?: int, name?: string, type: string, assignment_type?: string}>  $tagPayloads
     */
    public function assignFromPayloads(
        User $user,
        array $tagPayloads,
        TagSource $source,
        ?TagAssignmentType $defaultAssignment = null,
    ): void {
        $assignedIds = $this->tagResolution->resolveAndAssign($user, $tagPayloads, $source, $defaultAssignment);
        if ($assignedIds !== []) {
            $this->refreshProfileCaches($user);
        }
    }

    /** @return Collection<int, Tag> */
    public function fromLoadedRelation(User $user, TagAssignmentType $assignment): Collection
    {
        if (! $user->relationLoaded('tags')) {
            return $this->forUser($user, $assignment);
        }

        return $user->tags
            ->filter(fn (Tag $tag): bool => $tag->pivot?->assignment_type === $assignment->value)
            ->reject(fn (Tag $tag) => $tag->type === TagType::Behavior)
            ->sortBy([
                fn (Tag $tag) => $tag->type->value,
                fn (Tag $tag) => $tag->name,
            ])
            ->values();
    }

    /** @return Collection<int, Tag> */
    public function forUserCollectable(User $user, TagAssignmentType $assignment): Collection
    {
        if ($user->relationLoaded('tags')) {
            return $user->tags
                ->filter(fn (Tag $tag): bool => $tag->pivot?->assignment_type === $assignment->value)
                ->reject(fn (Tag $tag) => $tag->type === TagType::Behavior)
                ->sortBy([
                    fn (Tag $tag) => $tag->type->value,
                    fn (Tag $tag) => $tag->name,
                ])
                ->values();
        }

        return $this->forUser($user, $assignment)
            ->reject(fn (Tag $tag) => $tag->type === TagType::Behavior)
            ->values();
    }

    /** @return Collection<int, Tag> */
    public function behaviorTagsForUser(User $user): Collection
    {
        return $this->forUser($user, TagAssignmentType::Self)
            ->filter(fn (Tag $tag) => $tag->type === TagType::Behavior)
            ->values();
    }

    /** @return Collection<int, Tag> */
    public function forUser(User $user, TagAssignmentType $assignment): Collection
    {
        return $user->tags()
            ->wherePivot('assignment_type', $assignment->value)
            ->orderBy('tags.type')
            ->orderBy('tags.name')
            ->get();
    }

    /** @return array<string, list<Tag>> */
    public function groupedForUser(User $user, TagAssignmentType $assignment): array
    {
        $grouped = [];

        foreach ($this->forUser($user, $assignment) as $tag) {
            $grouped[$tag->type->value][] = $tag;
        }

        return $grouped;
    }

    /** @return list<int> */
    public function tagIdsForUser(User $user, TagAssignmentType $assignment): array
    {
        return $this->forUser($user, $assignment)->pluck('id')->all();
    }

    /**
     * Remove Self/Desired tags assigned from AI onboarding chat / match feedback.
     * Keeps PhotoAnalysis (Self Appearance) and BehaviorSynthesis tags.
     */
    public function clearAiOnboardingCollectableTags(User $user): void
    {
        $sources = [
            TagSource::AiOnboarding->value,
            TagSource::AiOnboardingCrossTopic->value,
        ];

        DB::table('tag_user')
            ->where('user_id', $user->id)
            ->whereIn('assignment_type', [
                TagAssignmentType::Self->value,
                TagAssignmentType::Desired->value,
            ])
            ->whereIn('source', $sources)
            ->delete();

        $this->refreshProfileCaches($user);
    }

    /**
     * Remove tags assigned during AI onboarding chat, behavior synthesis, and match
     * feedback. Also clears every Desired (partner-preference) assignment so tag
     * restart can rebuild preferences from scratch. Keeps PhotoAnalysis Self tags
     * and member-confirmed Self UserOwn picks.
     */
    public function clearOnboardingDerivedTags(User $user): void
    {
        $sources = [
            TagSource::AiOnboarding->value,
            TagSource::AiOnboardingCrossTopic->value,
            TagSource::BehaviorSynthesis->value,
        ];

        DB::table('tag_user')
            ->where('user_id', $user->id)
            ->where(function ($query) use ($sources): void {
                $query->whereIn('source', $sources)
                    ->orWhere('assignment_type', TagAssignmentType::Desired->value);
            })
            ->delete();

        $this->refreshProfileCaches($user);
    }

    /**
     * Remove every tag_user pivot except member-confirmed Self picks (UserOwn).
     * Used by admin-forced full re-onboarding so AI Self/Desired/Behavior/PhotoAnalysis
     * tags are rebuilt from scratch while UserOwn catalog picks stay.
     */
    public function clearAllTagsExceptOwn(User $user): void
    {
        DB::table('tag_user')
            ->where('user_id', $user->id)
            ->where(function ($query): void {
                $query->whereNull('source')
                    ->orWhere('source', '!=', TagSource::UserOwn->value);
            })
            ->delete();

        $this->refreshProfileCaches($user);
    }

    /** Remove every tag_user pivot for the member (including UserOwn mirrors). */
    public function clearAllTags(User $user): void
    {
        DB::table('tag_user')
            ->where('user_id', $user->id)
            ->delete();

        $this->refreshProfileCaches($user);
    }

    /**
     * Copy every Self tag on the source user onto the target as Desired.
     * Used by onboarding match-preview like reactions.
     */
    public function assignDesiredFromSelfTags(
        User $target,
        User $source,
        TagSource $sourceLabel = TagSource::AiOnboarding,
    ): void {
        $selfTags = $this->forUser($source, TagAssignmentType::Self);
        if ($selfTags->isEmpty()) {
            return;
        }

        $payloads = $selfTags
            ->map(static fn (Tag $tag): array => [
                'tag_id' => $tag->id,
                'type' => $tag->type->value,
                'assignment_type' => TagAssignmentType::Desired->value,
            ])
            ->values()
            ->all();

        $this->assignFromPayloads($target, $payloads, $sourceLabel, TagAssignmentType::Desired);
    }

    /**
     * Detach Desired pivot rows for the given tag ids (no-op when missing).
     * Does not touch Self (or other) assignment rows for the same tag.
     *
     * @param  list<int>  $tagIds
     */
    public function detachDesiredTagIds(User $user, array $tagIds): void
    {
        $tagIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $id): int => (int) $id, $tagIds),
            static fn (int $id): bool => $id > 0,
        )));

        if ($tagIds === []) {
            return;
        }

        DB::table('tag_user')
            ->where('user_id', $user->id)
            ->where('assignment_type', TagAssignmentType::Desired->value)
            ->whereIn('tag_id', $tagIds)
            ->delete();

        $this->refreshProfileCaches($user);
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{self: list<int>, desired: list<int>}>
     */
    public function tagIdsByUserIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $rows = DB::table('tag_user')
            ->whereIn('user_id', $userIds)
            ->whereIn('assignment_type', [
                TagAssignmentType::Self->value,
                TagAssignmentType::Desired->value,
            ])
            ->select(['user_id', 'tag_id', 'assignment_type'])
            ->get();

        $grouped = [];
        foreach ($userIds as $userId) {
            $grouped[$userId] = [
                'self' => [],
                'desired' => [],
            ];
        }

        foreach ($rows as $row) {
            $userId = (int) $row->user_id;
            $tagId = (int) $row->tag_id;
            if ($row->assignment_type === TagAssignmentType::Self->value) {
                $grouped[$userId]['self'][] = $tagId;
            } elseif ($row->assignment_type === TagAssignmentType::Desired->value) {
                $grouped[$userId]['desired'][] = $tagId;
            }
        }

        return $grouped;
    }

    private function refreshProfileCaches(User $user): void
    {
        app(ProfileResponseCache::class)->forgetPublicForTarget((int) $user->id);
        app(ProfileService::class)->warmOwn($user->fresh([
            'province',
            'city',
            'profilePhotos',
            'ownTags',
        ]) ?? $user);
    }
}
