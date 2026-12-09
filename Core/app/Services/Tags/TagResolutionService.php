<?php

namespace App\Services\Tags;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;

class TagResolutionService
{
    public function __construct(
        private readonly TagService $tags,
    ) {}

    /**
     * @param  list<array{tag_id?: int, name?: string, type: string, assignment_type?: string, cross_topic?: bool}>  $payloads
     * @return list<int>
     */
    public function resolveAndAssign(
        User $user,
        array $payloads,
        TagSource $source,
        ?TagAssignmentType $defaultAssignment = null,
    ): array {
        $assignedIds = [];

        foreach ($payloads as $payload) {
            $type = TagType::tryFrom((string) ($payload['type'] ?? ''));
            if ($type === null) {
                continue;
            }

            $assignment = TagAssignmentType::tryFrom((string) ($payload['assignment_type'] ?? ''))
                ?? $defaultAssignment
                ?? TagAssignmentType::Self;

            $tagSource = (($payload['cross_topic'] ?? false) === true && $source === TagSource::AiOnboarding)
                ? TagSource::AiOnboardingCrossTopic
                : $source;

            $tagIdsToAssign = [];

            if (isset($payload['tag_id'])) {
                $tagId = (int) $payload['tag_id'];
                if ($tagId > 0 && $this->activeCatalogIdExists($tagId, $type)) {
                    $tagIdsToAssign[] = $tagId;
                }
            }

            $name = trim((string) ($payload['name'] ?? ''));
            if ($name !== '') {
                $existing = $this->tags->findActive($name, $type);
                if ($existing !== null && ! in_array($existing->id, $tagIdsToAssign, true)) {
                    $tagIdsToAssign[] = $existing->id;
                }
            }

            if ($tagIdsToAssign === []) {
                continue;
            }

            foreach ($tagIdsToAssign as $tagId) {
                $alreadyAssigned = $user->tags()
                    ->where('tags.id', $tagId)
                    ->wherePivot('assignment_type', $assignment->value)
                    ->exists();

                if ($alreadyAssigned) {
                    continue;
                }

                // Attach (not syncWithoutDetaching): the same catalog tag may exist under
                // both Self and Desired; BelongsToMany sync keys only by tag_id.
                $user->tags()->attach($tagId, [
                    'assignment_type' => $assignment->value,
                    'source' => $tagSource->value,
                ]);
                $assignedIds[] = $tagId;
            }
        }

        return $assignedIds;
    }

    /** @return list<array{id: int, name: string}> */
    public function catalogForType(TagType $type, int $limit = 120): array
    {
        return Tag::query()
            ->where('type', $type)
            ->where('is_active', true)
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name'])
            ->map(fn (Tag $tag) => ['id' => $tag->id, 'name' => $tag->name])
            ->values()
            ->all();
    }

    private function activeCatalogIdExists(int $tagId, TagType $type): bool
    {
        return Tag::query()
            ->whereKey($tagId)
            ->where('type', $type)
            ->where('is_active', true)
            ->exists();
    }
}
