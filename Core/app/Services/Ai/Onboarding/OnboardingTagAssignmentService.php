<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\TagAssignmentType;
use App\Enums\TagSource;
use App\Enums\TagType;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceByGroupNormalizer;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Tags\TagAssignmentService;
use App\Services\Tags\TagResolutionService;

class OnboardingTagAssignmentService
{
    /** @var list<string> */
    private const GENERIC_BANLIST = [
        'great', 'good', 'ok', 'okay', 'nice', 'awesome', 'cool', 'fine',
        'yes', 'no', 'sure', 'maybe', 'idk', 'whatever', 'normal', 'regular',
        'meh', 'fun', 'happy', 'sad', 'love', 'like', 'hate',
        'عالی', 'خوب', 'بد', 'باشه', 'آره', 'بله', 'نه', 'خیر', 'نمی‌دونم', 'نمیدونم',
    ];

    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
        private readonly TagResolutionService $tagResolution,
        private readonly AiOnboardingRequirementsService $requirements,
    ) {}

    /**
     * Assign catalog ids only. Unknown / wrong-type ids are dropped.
     *
     * @param  list<int>  $tagIds
     * @param  list<TagType>  $allowedTypes
     */
    public function applyCatalogTagIds(
        User $user,
        array $tagIds,
        TagAssignmentType $assignment,
        array $allowedTypes,
        int $maxPerType = OnboardingTagExtractEvidenceBuilder::MAX_PER_TYPE,
    ): int {
        $allowedValues = [];
        foreach ($allowedTypes as $type) {
            $allowedValues[$type->value] = true;
        }

        $tags = Tag::query()
            ->whereIn('id', array_values(array_unique(array_filter($tagIds, fn (int $id) => $id > 0))))
            ->where('is_active', true)
            ->get(['id', 'type']);

        $byId = $tags->keyBy('id');
        $perType = [];
        $payloads = [];

        foreach ($tagIds as $id) {
            $tag = $byId->get($id);
            if ($tag === null) {
                continue;
            }
            $typeValue = $tag->type->value;
            if (! isset($allowedValues[$typeValue])) {
                continue;
            }
            $count = $perType[$typeValue] ?? 0;
            if ($count >= $maxPerType) {
                continue;
            }
            $perType[$typeValue] = $count + 1;
            $payloads[] = [
                'tag_id' => $tag->id,
                'type' => $typeValue,
                'assignment_type' => $assignment->value,
            ];
        }

        if ($payloads === []) {
            return 0;
        }

        $before = $this->countAssignments($user, $assignment);
        $this->tagAssignments->assignFromPayloads($user, $payloads, TagSource::AiOnboarding, $assignment);

        return $this->countAssignments($user->fresh(), $assignment) - $before;
    }

    /**
     * @param  array<string, int|list<int>|null>  $byGroup
     * @param  list<array{slug: string, selection_mode: string, max: int, options: list<array{id: int, name: string}>}>  $groups
     */
    public function applyDesiredAppearanceByGroup(User $user, array $byGroup, array $groups): int
    {
        $byGroup = OnboardingAppearanceByGroupNormalizer::normalize($byGroup, $groups);

        $indexed = [];
        foreach ($groups as $group) {
            $slug = (string) ($group['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $optionIds = [];
            foreach ($group['options'] ?? [] as $option) {
                $id = (int) ($option['id'] ?? 0);
                if ($id > 0) {
                    $optionIds[$id] = true;
                }
            }
            $indexed[$slug] = [
                'mode' => (string) ($group['selection_mode'] ?? 'single'),
                'max' => max(1, (int) ($group['max'] ?? 1)),
                'options' => $optionIds,
            ];
        }

        $payloads = [];
        $seen = [];
        foreach ($byGroup as $slug => $value) {
            $slug = (string) $slug;
            if (! isset($indexed[$slug]) || $value === null || $value === '') {
                continue;
            }
            $meta = $indexed[$slug];
            $rawIds = is_array($value) ? $value : [$value];
            $ids = [];
            foreach ($rawIds as $raw) {
                $id = (int) $raw;
                if ($id <= 0 || ! isset($meta['options'][$id]) || isset($seen[$id])) {
                    continue;
                }
                $ids[] = $id;
                $seen[$id] = true;
            }
            if ($ids === []) {
                continue;
            }
            if ($meta['mode'] !== 'multi') {
                $ids = [reset($ids)];
            } else {
                $ids = array_slice($ids, 0, $meta['max']);
            }
            foreach ($ids as $id) {
                $payloads[] = [
                    'tag_id' => $id,
                    'type' => TagType::Appearance->value,
                    'assignment_type' => TagAssignmentType::Desired->value,
                ];
            }
        }

        if ($payloads === []) {
            return 0;
        }

        $before = $this->countAssignments($user, TagAssignmentType::Desired);
        $this->tagAssignments->assignFromPayloads(
            $user,
            $payloads,
            TagSource::AiOnboarding,
            TagAssignmentType::Desired,
        );

        return $this->countAssignments($user->fresh(), TagAssignmentType::Desired) - $before;
    }

    private function countAssignments(User $user, TagAssignmentType $assignment): int
    {
        return $user->tags()->wherePivot('assignment_type', $assignment->value)->count();
    }

    /**
     * Force assignment_type from active phase tokens so AI omissions (default Self) do not
     * drop Desired Appearance tags in multi-type blocks.
     *
     * @param  list<array{tag_id?: int, name?: string, type?: string, assignment_type?: string, cross_topic?: bool}>  $tags
     * @param  list<string>  $phaseTokens  e.g. ['desired_tags_Appearance', 'desired_tags_Values']
     * @return list<array{tag_id?: int, name?: string, type?: string, assignment_type?: string, cross_topic?: bool}>
     */
    public function normalizeTagsForPhases(array $tags, array $phaseTokens): array
    {
        $typeToAssignment = [];

        foreach ($phaseTokens as $token) {
            if (! OnboardingPhase::isTagPhase($token)) {
                continue;
            }

            $typeValue = OnboardingPhase::tagTypeValue($token);
            $assignment = OnboardingPhase::assignmentTypeForPhase($token);

            if ($typeValue === null || $assignment === null || TagType::tryFrom($typeValue) === null) {
                continue;
            }

            $typeToAssignment[$typeValue] = $assignment->value;
        }

        if ($typeToAssignment === []) {
            return $tags;
        }

        $output = [];

        foreach ($tags as $tag) {
            $type = (string) ($tag['type'] ?? '');

            if ($type !== '' && isset($typeToAssignment[$type])) {
                $tag['assignment_type'] = $typeToAssignment[$type];
            }

            $output[] = $tag;
        }

        return $output;
    }

    /**
     * @param  list<array{tag_id?: int, name?: string, type?: string, assignment_type?: string}>  $tags
     */
    public function applyExtractedTags(User $user, array $tags): void
    {
        $grouped = [];

        foreach ($tags as $tag) {
            $type = (string) ($tag['type'] ?? '');
            $name = trim((string) ($tag['name'] ?? ''));
            $assignment = (string) ($tag['assignment_type'] ?? TagAssignmentType::Self->value);

            if ($type === '' || $type === TagType::Behavior->value || ! $this->isQualityName($name)) {
                continue;
            }
            // Drop chat Self Appearance when photo analysis owns that signal.
            if (
                $assignment === TagAssignmentType::Self->value
                && $type === TagType::Appearance->value
                && $this->requirements->photoAnalysisEnabled()
            ) {
                continue;
            }

            $tag['name'] = $name;
            $grouped[$assignment][] = $tag;
        }

        foreach ($grouped as $assignmentValue => $payloads) {
            $assignment = TagAssignmentType::tryFrom($assignmentValue);
            if ($assignment === null || $payloads === []) {
                continue;
            }

            $this->tagAssignments->assignFromPayloads(
                $user,
                $payloads,
                TagSource::AiOnboarding,
                $assignment,
            );
        }
    }

    /** @return list<array{id: int, name: string}>|null */
    public function catalogForPhase(string $phase): ?array
    {
        $typeValue = OnboardingPhase::tagTypeValue($phase);
        if ($typeValue === null) {
            return null;
        }

        $type = TagType::tryFrom($typeValue);
        if ($type === null) {
            return null;
        }

        return $this->tagResolution->catalogForType($type);
    }

    /**
     * @param  list<array{name?: string, type?: string}>  $tags
     * @return list<array{name: string, type: string, assignment_type: string}>
     */
    public function filterBehaviorTags(array $tags): array
    {
        $output = [];
        $seenNames = [];

        foreach ($tags as $tag) {
            $name = trim((string) ($tag['name'] ?? ''));
            if (! $this->isQualityName($name)) {
                continue;
            }

            $normalized = mb_strtolower($name);
            if (in_array($normalized, $seenNames, true)) {
                continue;
            }
            $seenNames[] = $normalized;

            $output[] = [
                'name' => $name,
                'type' => TagType::Behavior->value,
                'assignment_type' => TagAssignmentType::Self->value,
            ];
        }

        return $output;
    }

    private function isQualityName(string $name): bool
    {
        $trimmed = trim($name);
        if ($trimmed === '' || mb_strlen($trimmed) < 2) {
            return false;
        }

        $normalized = mb_strtolower($trimmed);
        if (in_array($normalized, self::GENERIC_BANLIST, true)) {
            return false;
        }

        if (mb_strlen($trimmed) > 64) {
            return false;
        }

        return true;
    }
}
