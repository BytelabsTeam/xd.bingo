<?php

namespace App\Services\Profile;

use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\User;
use App\Models\UserMoreInfo;
use App\Services\Tags\TagAssignmentService;

class ProfileCompletionService
{
    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
    ) {}

    public function currentVersion(): int
    {
        return (int) config('nahsenas.profile_completion.current_version', 2);
    }

    /**
     * @return array{
     *     height?: bool,
     *     own_tags_min?: int,
     *     bio?: bool,
     *     more_info?: bool,
     *     self_tags_per_type?: bool,
     *     primary_photo?: bool
     * }
     */
    public function requirementsFor(int $version): array
    {
        $all = config('nahsenas.profile_completion.requirements', []);
        $rules = $all[$version] ?? $all[(string) $version] ?? null;

        return is_array($rules) ? $rules : [];
    }

    public function meetsRequirements(User $user, int $version): bool
    {
        $rules = $this->requirementsFor($version);
        if ($rules === []) {
            return false;
        }

        if (! empty($rules['bio']) && ! $this->hasNonEmptyBio($user)) {
            return false;
        }

        if (! empty($rules['height']) && $user->height === null) {
            return false;
        }

        if (! empty($rules['more_info']) && ! $this->hasCompleteMoreInfo($user)) {
            return false;
        }

        $ownTagsMin = (int) ($rules['own_tags_min'] ?? 0);
        if ($ownTagsMin > 0) {
            $count = $user->relationLoaded('ownTags')
                ? $user->ownTags->count()
                : $user->ownTags()->count();

            if ($count < $ownTagsMin) {
                return false;
            }
        }

        if (! empty($rules['self_tags_per_type']) && ! $this->hasSelfTagPerCollectableType($user)) {
            return false;
        }

        if (! empty($rules['primary_photo']) && ! $this->hasPrimaryPhoto($user)) {
            return false;
        }

        return true;
    }

    /**
     * Recompute profile_completed for the current version (no reward grant).
     */
    public function sync(User $user): User
    {
        $version = $this->currentVersion();
        $meets = $this->meetsRequirements($user, $version);
        $grantedVersion = $user->profile_completion_version !== null
            ? (int) $user->profile_completion_version
            : null;

        if (! $meets) {
            if ($user->profile_completed) {
                $user->update(['profile_completed' => false]);
                $user->refresh();
            }

            return $user;
        }

        $needsVersionStamp = $grantedVersion === null || $grantedVersion < $version;

        if ($needsVersionStamp) {
            $user->update([
                'profile_completed' => true,
                'profile_completion_version' => $version,
            ]);
            $user->refresh();

            return $user;
        }

        if (! $user->profile_completed) {
            $user->update(['profile_completed' => true]);
            $user->refresh();
        }

        return $user;
    }

    private function hasNonEmptyBio(User $user): bool
    {
        return $user->bio !== null && trim((string) $user->bio) !== '';
    }

    private function hasCompleteMoreInfo(User $user): bool
    {
        /** @var UserMoreInfo|null $info */
        $info = $user->relationLoaded('moreInfo')
            ? $user->moreInfo
            : $user->moreInfo()->first();

        if ($info === null) {
            return false;
        }

        if ($info->job === null || trim((string) $info->job) === '') {
            return false;
        }
        if ($info->education === null) {
            return false;
        }
        if ($info->field_of_study === null || trim((string) $info->field_of_study) === '') {
            return false;
        }
        if ($info->exercise === null) {
            return false;
        }
        if ($info->drinking === null) {
            return false;
        }
        if ($info->smoking === null) {
            return false;
        }

        return true;
    }

    private function hasSelfTagPerCollectableType(User $user): bool
    {
        $selfTags = $this->tagAssignments->forUserCollectable($user, TagAssignmentType::Self);
        $presentTypes = $selfTags
            ->map(static fn ($tag): string => $tag->type instanceof TagType ? $tag->type->value : (string) $tag->type)
            ->unique()
            ->all();

        foreach (TagType::collectableCases() as $type) {
            if (! in_array($type->value, $presentTypes, true)) {
                return false;
            }
        }

        return true;
    }

    private function hasPrimaryPhoto(User $user): bool
    {
        $photos = $user->relationLoaded('profilePhotos')
            ? $user->profilePhotos
            : $user->profilePhotos()->get();

        if ($photos->isEmpty()) {
            return false;
        }

        return $photos->contains(static fn ($photo): bool => (bool) $photo->is_primary);
    }
}
