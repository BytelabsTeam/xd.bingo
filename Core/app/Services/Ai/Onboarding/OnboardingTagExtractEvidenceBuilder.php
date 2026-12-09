<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\Gender;
use App\Enums\OwnTagGroupSelectionMode;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\OwnTagGroup;
use App\Models\Tag;
use App\Models\User;
use App\Services\Ai\Onboarding\Support\OnboardingTagPromptResolver;
use App\Support\OwnTagAppearanceGroups;

class OnboardingTagExtractEvidenceBuilder
{
    public const TARGET_PER_TYPE = 3;

    public const MAX_PER_TYPE = 5;

    public const STEP_SELF_SOFT = 'self_tags_life_values';

    public const STEP_DESIRED_APPEARANCE = 'desired_tags_appearance';

    public const STEP_DESIRED_SOFT = 'desired_tags_preferences';

    public function __construct(
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingTagPromptResolver $tagPrompts,
    ) {}

    /**
     * @return list<array{id: int, name: string, type: string}>
     */
    public function compactSoftCatalog(): array
    {
        $types = [
            TagType::Personality,
            TagType::Habits,
            TagType::Lifestyle,
            TagType::Interests,
            TagType::Values,
        ];

        return Tag::query()
            ->where('is_active', true)
            ->whereIn('type', $types)
            ->orderBy('type')
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->map(fn (Tag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'type' => $tag->type->value,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{slug: string, name: string, selection_mode: string, max: int, options: list<array{id: int, name: string}>}>
     */
    public function appearanceGroupsForPartner(?Gender $partnerGender): array
    {
        $groups = OwnTagGroup::query()
            ->where('category', TagType::Appearance)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        if ($groups->isEmpty()) {
            return $this->appearanceGroupsFromCanonicalMap($partnerGender);
        }

        $out = [];
        foreach ($groups as $group) {
            if ($partnerGender !== null && ! $group->isVisibleTo($partnerGender)) {
                continue;
            }
            $options = [];
            $tags = Tag::query()
                ->where('group_id', $group->id)
                ->where('type', TagType::Appearance)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name']);
            foreach ($tags as $tag) {
                $options[] = ['id' => $tag->id, 'name' => $tag->name];
            }
            if ($options === []) {
                continue;
            }
            $out[] = [
                'slug' => (string) $group->slug,
                'name' => (string) $group->name,
                'selection_mode' => $group->selection_mode instanceof OwnTagGroupSelectionMode
                    ? $group->selection_mode->value
                    : (string) $group->selection_mode,
                'max' => max(1, (int) $group->max_selections),
                'options' => $options,
            ];
        }

        return $out !== [] ? $out : $this->appearanceGroupsFromCanonicalMap($partnerGender);
    }

    /**
     * @return array{question: string, answer: string}
     */
    public function stepQa(AiOnboardingSession $session, string $stepKey, string $locale): array
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $stepData = $this->stepRegistry->findInSnapshot($snapshot, $stepKey);
        $question = $this->tagPrompts->askForStep($stepData, $stepKey, $locale);

        $stored = trim((string) (($session->hardcoded_progress[$stepKey]['answer'] ?? '')));
        if ($stored !== '') {
            return ['question' => $question, 'answer' => $stored];
        }

        $needles = $this->askNeedlesForStep($stepData, $stepKey);
        $answer = $this->userAnswerAfterQuestion($session->messages ?? [], $needles);

        return ['question' => $question, 'answer' => $answer];
    }

    /**
     * @return list<array{role: string, content: string}>
     */
    public function evidenceMessages(string $question, string $answer, string $extra = ''): array
    {
        $body = trim("Question:\n{$question}\n\nAnswer:\n{$answer}".($extra !== '' ? "\n\n{$extra}" : ''));

        return [['role' => 'user', 'content' => $body !== '' ? $body : '(empty)']];
    }

    /**
     * Rich match-preview evidence for Desired Appearance + Desired soft extracts.
     * Includes verdict, optional reason, and each candidate's Self appearance/soft tags
     * so the LLM can choose catalog tags under caps — never copy wholesale.
     */
    public function matchPreviewBlock(AiOnboardingSession $session): string
    {
        $feedback = is_array($session->match_feedback) ? $session->match_feedback : [];
        $entries = is_array($feedback['entries'] ?? null) ? $feedback['entries'] : [];
        if ($entries === []) {
            return '';
        }

        $candidateIds = [];
        foreach ($entries as $entry) {
            $id = (int) ($entry['candidate_id'] ?? 0);
            if ($id > 0) {
                $candidateIds[] = $id;
            }
        }
        $candidateIds = array_values(array_unique($candidateIds));
        if ($candidateIds === []) {
            return '';
        }

        $candidates = User::query()
            ->whereIn('id', $candidateIds)
            ->with(['tags' => static fn ($q) => $q->wherePivot('assignment_type', TagAssignmentType::Self->value)])
            ->get()
            ->keyBy('id');

        $blocks = [];
        $index = 0;
        foreach ($entries as $entry) {
            $candidateId = (int) ($entry['candidate_id'] ?? 0);
            if ($candidateId <= 0) {
                continue;
            }
            $index++;
            $liked = (bool) ($entry['liked'] ?? false);
            $verdict = $liked ? 'liked' : 'disliked';
            $reason = trim((string) ($entry['reason'] ?? ''));
            $candidate = $candidates->get($candidateId);

            $appearance = [];
            $soft = [];
            if ($candidate !== null) {
                foreach ($candidate->tags as $tag) {
                    if (! $tag->type instanceof TagType) {
                        continue;
                    }
                    $label = sprintf('%s (id=%d)', $tag->name, $tag->id);
                    if ($tag->type === TagType::Appearance) {
                        $appearance[] = $label;

                        continue;
                    }
                    if (in_array($tag->type, [
                        TagType::Personality,
                        TagType::Habits,
                        TagType::Lifestyle,
                        TagType::Interests,
                        TagType::Values,
                    ], true)) {
                        $soft[] = sprintf('%s (id=%d, %s)', $tag->name, $tag->id, $tag->type->value);
                    }
                }
            }

            $chunk = [
                "Candidate #{$index} (user_id={$candidateId}) [{$verdict}]",
                'Reason: '.($reason !== '' ? $reason : '(none)'),
                'Self appearance tags: '.($appearance !== [] ? implode(', ', $appearance) : '(none)'),
                'Self soft tags: '.($soft !== [] ? implode(', ', $soft) : '(none)'),
            ];
            $blocks[] = implode("\n", $chunk);
        }

        if ($blocks === []) {
            return '';
        }

        return "Use as preference evidence only. Do NOT copy every tag — select under target/max caps.\n"
            .implode("\n\n", $blocks);
    }

    public function partnerGenderFor(User $user): ?Gender
    {
        return $user->gender?->oppositeForPartnerAppearance();
    }

    /**
     * @param  list<array{role?: string, content?: string, content_type?: string}>  $messages
     * @param  list<string>  $needles
     */
    private function userAnswerAfterQuestion(array $messages, array $needles): string
    {
        $needles = array_values(array_filter(array_map('trim', $needles), fn (string $n) => $n !== ''));
        $takeNextUser = $needles === [];

        foreach ($messages as $message) {
            $role = (string) ($message['role'] ?? '');
            $content = trim((string) ($message['content'] ?? ''));
            if ($role === 'assistant' && $content !== '' && $this->assistantMatchesAsk($content, $needles)) {
                $takeNextUser = true;

                continue;
            }
            if ($takeNextUser && $role === 'user' && ($message['content_type'] ?? '') !== 'image' && $content !== '') {
                return $content;
            }
        }

        return '';
    }

    /**
     * @param  array<string, mixed>|null  $stepData
     * @return list<string>
     */
    private function askNeedlesForStep(?array $stepData, string $stepKey): array
    {
        $needles = [
            $this->tagPrompts->askForStep($stepData, $stepKey, 'fa'),
            $this->tagPrompts->askForStep($stepData, $stepKey, 'en'),
        ];
        $unique = [];
        foreach ($needles as $needle) {
            $needle = trim($needle);
            if ($needle === '' || in_array($needle, $unique, true)) {
                continue;
            }
            $unique[] = $needle;
            $prefix = mb_substr($needle, 0, 32);
            if ($prefix !== '' && $prefix !== $needle) {
                $unique[] = $prefix;
            }
        }

        return $unique;
    }

    /**
     * @param  list<string>  $needles
     */
    private function assistantMatchesAsk(string $content, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($content, $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{slug: string, name: string, selection_mode: string, max: int, options: list<array{id: int, name: string}>}>
     */
    private function appearanceGroupsFromCanonicalMap(?Gender $partnerGender): array
    {
        $nameToSlug = OwnTagAppearanceGroups::nameToGroupSlug();
        $definitions = [];
        foreach (OwnTagAppearanceGroups::definitions() as $definition) {
            $slug = (string) ($definition['slug'] ?? '');
            if ($slug === '') {
                continue;
            }
            $visible = $definition['visible_to_gender'] ?? null;
            if ($partnerGender !== null && is_string($visible) && $visible !== '') {
                $required = Gender::tryFrom($visible);
                if ($required !== null && $partnerGender !== $required) {
                    continue;
                }
            }
            $definitions[$slug] = $definition;
        }

        $tags = Tag::query()
            ->where('type', TagType::Appearance)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $grouped = [];
        foreach ($tags as $tag) {
            $slug = $nameToSlug[$tag->name] ?? null;
            if ($slug === null || ! isset($definitions[$slug])) {
                continue;
            }
            $grouped[$slug][] = ['id' => $tag->id, 'name' => $tag->name];
        }

        $out = [];
        foreach ($definitions as $slug => $definition) {
            $options = $grouped[$slug] ?? [];
            if ($options === []) {
                continue;
            }
            $out[] = [
                'slug' => $slug,
                'name' => (string) ($definition['name'] ?? $slug),
                'selection_mode' => (string) ($definition['selection_mode'] ?? 'single'),
                'max' => max(1, (int) ($definition['max_selections'] ?? 1)),
                'options' => $options,
            ];
        }

        return $out;
    }
}
