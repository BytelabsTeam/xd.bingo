<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Enums\AiOnboardingStepKind;
use App\Enums\OwnTagGroupSelectionMode;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\OwnTag;
use App\Models\OwnTagGroup;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceGroupCopy;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceOwnTagSupport;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\OwnTags\OwnTagAssignmentService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Collection;

class AppearanceOwnTagPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OwnTagAssignmentService $ownTags,
        private readonly OnboardingAppearanceOwnTagSupport $appearanceSupport,
        private readonly TagPhaseHandler $tagPhaseHandler,
        private readonly HardcodedMessagePhaseHandler $hardcoded,
        private readonly OnboardingPromptCopy $copy,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        return $this->handleSelection($user, $session, $messages, $locale, null);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  list<int>|null  $ownTagIds
     */
    public function handleSelection(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
        ?array $ownTagIds,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        if (! OnboardingPhase::isOwnTagAppearancePhase($phase)) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        if ($this->appearanceSupport->profileAppearanceComplete($user)) {
            OnboardingStepProgress::markAnswered($session, OnboardingAppearanceGroupCopy::STEP_KEY);
            $session->refresh();

            return $this->statusResponder->build($session, $user, $locale);
        }

        $step = $this->stepFromSession($session);
        $groups = $this->appearanceSupport->visibleGroups($user->gender);
        if ($groups->isEmpty()) {
            OnboardingStepProgress::markAnswered($session, OnboardingAppearanceGroupCopy::STEP_KEY);
            $session->refresh();

            return $this->statusResponder->build($session, $user, $locale);
        }

        $progress = $this->progress($session);
        $currentSlug = is_string($progress['current_group_slug'] ?? null)
            ? (string) $progress['current_group_slug']
            : null;

        if ($currentSlug === null || ! $groups->contains(fn (OwnTagGroup $g) => $g->slug === $currentSlug)) {
            $currentSlug = (string) $groups->first()->slug;
            $this->saveProgress($session, [
                'current_group_slug' => $currentSlug,
                'selected' => is_array($progress['selected'] ?? null) ? $progress['selected'] : [],
                'answered' => false,
                'intro_sent' => (bool) ($progress['intro_sent'] ?? false),
            ]);
            $progress = $this->progress($session);
        }

        if ($ownTagIds === null || $ownTagIds === []) {
            $progress = $this->progress($session);
            if ((bool) ($progress['intro_sent'] ?? false)) {
                $invalid = $this->localized(
                    $step['prompts']['invalid'] ?? null,
                    OnboardingAppearanceGroupCopy::invalidSelection(),
                    $locale,
                );
                $messages[] = ['role' => 'assistant', 'content' => $invalid];
                $ask = OnboardingAppearanceGroupCopy::resolveAsk($step, (string) $progress['current_group_slug'], $locale);
                $messages[] = ['role' => 'assistant', 'content' => $ask];
                $session->update([
                    'messages' => $messages,
                    'missing_requirements' => $missing,
                ]);

                return $this->statusResponder->build(
                    $session->fresh(),
                    $user,
                    $locale,
                    pendingReplies: [$invalid, $ask],
                );
            }

            return $this->askCurrent($user, $session, $messages, $locale, $step, $groups, $progress);
        }

        $group = $groups->first(fn (OwnTagGroup $g) => $g->slug === $currentSlug);
        if ($group === null) {
            throw new BusinessRuleException(
                'Appearance group is not available.',
                ApiErrorCode::ProfileOwnTagsGroupInvalid,
            );
        }

        $validatedIds = $this->validateSelection($group, $ownTagIds);
        $selected = is_array($progress['selected'] ?? null) ? $progress['selected'] : [];
        $selected[$group->slug] = $validatedIds;

        $labels = OwnTag::query()
            ->whereIn('id', $validatedIds)
            ->pluck('name')
            ->all();
        $userLabel = implode('، ', array_map('strval', $labels));
        if ($userLabel !== '') {
            $lastIdx = array_key_last($messages);
            if ($lastIdx !== null && ($messages[$lastIdx]['role'] ?? '') === 'user') {
                $messages[$lastIdx]['content'] = $userLabel;
            }
        }

        $nextGroup = $this->nextUnansweredGroup($groups, $selected);
        if ($nextGroup === null) {
            $allIds = $this->flattenSelected($selected);
            $this->ownTags->syncAppearanceForUser($user, $allIds);
            OnboardingStepProgress::markAnswered($session, OnboardingAppearanceGroupCopy::STEP_KEY);
            $this->saveProgress($session, [
                'current_group_slug' => $group->slug,
                'selected' => $selected,
                'answered' => true,
                'intro_sent' => true,
            ]);

            $wrap = $this->localized($step['prompts']['wrap_up'] ?? null, OnboardingAppearanceGroupCopy::wrapUp(), $locale);
            $messages[] = ['role' => 'assistant', 'content' => $wrap];
            $user->refresh();
            $missing = $this->requirements->computeMissingRequirements($user, $session->fresh());
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            // Bundle the next step's opening in this same turn — otherwise the client
            // only sees wrap_up and the user's next free-text answer is consumed by
            // the following tag/hardcoded phase without that phase's question.
            return $this->bundleWithNextPhase(
                $user->fresh(),
                $session->fresh(),
                $messages,
                $wrap,
                $locale,
            );
        }

        $this->saveProgress($session, [
            'current_group_slug' => $nextGroup->slug,
            'selected' => $selected,
            'answered' => false,
            'intro_sent' => true,
        ]);

        $ask = OnboardingAppearanceGroupCopy::resolveAsk($step, $nextGroup->slug, $locale);
        $messages[] = ['role' => 'assistant', 'content' => $ask];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $missing,
        ]);

        return $this->statusResponder->build($session->fresh(), $user, $locale, $ask);
    }

    /**
     * Emit the current appearance question without consuming a selection.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function askOpening(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
    ): AiOnboardingStatusResource {
        if ($this->appearanceSupport->profileAppearanceComplete($user)) {
            OnboardingStepProgress::markAnswered($session, OnboardingAppearanceGroupCopy::STEP_KEY);

            return $this->statusResponder->build($session->fresh(), $user, $locale);
        }

        $step = $this->stepFromSession($session);
        $groups = $this->appearanceSupport->visibleGroups($user->gender);
        $progress = $this->progress($session);

        return $this->askCurrent($user, $session, $messages, $locale, $step, $groups, $progress);
    }

    /**
     * @return array{
     *     group_slug: string,
     *     group_name: string,
     *     selection_mode: string,
     *     min_selections: int,
     *     max_selections: int,
     *     free_text_allowed: false,
     *     options: list<array{own_tag_id: int, label: string}>
     * }|null
     */
    public function selectionPayload(?AiOnboardingSession $session, ?User $user, ?string $conversationPhase): ?array
    {
        if ($session === null || $user === null || ! OnboardingPhase::isOwnTagAppearancePhase((string) $conversationPhase)) {
            return null;
        }

        if (OnboardingStepProgress::isAnswered($session, OnboardingAppearanceGroupCopy::STEP_KEY)) {
            return null;
        }

        if ($this->appearanceSupport->profileAppearanceComplete($user)) {
            return null;
        }

        $groups = $this->appearanceSupport->visibleGroups($user->gender);
        if ($groups->isEmpty()) {
            return null;
        }

        $progress = $this->progress($session);
        $slug = is_string($progress['current_group_slug'] ?? null)
            ? (string) $progress['current_group_slug']
            : (string) $groups->first()->slug;

        $group = $groups->first(fn (OwnTagGroup $g) => $g->slug === $slug) ?? $groups->first();
        if ($group === null) {
            return null;
        }

        $options = OwnTag::query()
            ->where('group_id', $group->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(static fn (OwnTag $tag): array => [
                'own_tag_id' => (int) $tag->id,
                'label' => (string) $tag->name,
            ])
            ->values()
            ->all();

        return [
            'group_slug' => $group->slug,
            'group_name' => $group->name,
            'selection_mode' => $group->selection_mode instanceof OwnTagGroupSelectionMode
                ? $group->selection_mode->value
                : (string) $group->selection_mode,
            'min_selections' => (int) $group->min_selections,
            'max_selections' => (int) $group->max_selections,
            'free_text_allowed' => false,
            'options' => $options,
        ];
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     * @param  array<string, mixed>|null  $step
     * @param  Collection<int, OwnTagGroup>  $groups
     * @param  array<string, mixed>  $progress
     */
    private function askCurrent(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
        ?array $step,
        Collection $groups,
        array $progress,
    ): AiOnboardingStatusResource {
        if ($groups->isEmpty()) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        $slug = is_string($progress['current_group_slug'] ?? null)
            ? (string) $progress['current_group_slug']
            : (string) $groups->first()->slug;

        $pending = [];
        $introSent = (bool) ($progress['intro_sent'] ?? false);
        if (! $introSent) {
            $intro = $this->localized($step['prompts']['intro'] ?? null, OnboardingAppearanceGroupCopy::intro(), $locale);
            $messages[] = ['role' => 'assistant', 'content' => $intro];
            $pending[] = $intro;
            $introSent = true;
        }

        $ask = OnboardingAppearanceGroupCopy::resolveAsk($step, $slug, $locale);
        $messages[] = ['role' => 'assistant', 'content' => $ask];
        $pending[] = $ask;

        $this->saveProgress($session, [
            'current_group_slug' => $slug,
            'selected' => is_array($progress['selected'] ?? null) ? $progress['selected'] : [],
            'answered' => false,
            'intro_sent' => $introSent,
        ]);

        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $missing,
        ]);

        return $this->statusResponder->build(
            $session->fresh(),
            $user,
            $locale,
            pendingReplies: $pending,
        );
    }

    /**
     * After Self Appearance completes, open the next phase in the same response
     * (tag ask, hardcoded opening, or photo intro) so wrap_up is not a dead-end turn.
     *
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function bundleWithNextPhase(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $wrapUp,
        string $locale,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $nextPhase = $this->phaseResolver->resolve($missing, $session, $user);

        if (OnboardingPhase::isTagPhase($nextPhase)) {
            $snapshot = $this->stepRegistry->resolveStepsFor($session);
            $nextStepData = $this->stepRegistry->findInSnapshot($snapshot, $nextPhase);
            $nextAsk = $this->tagPhaseHandler->generateReply(
                $user,
                $session,
                $locale,
                'ask',
                $nextPhase,
                $messages,
                stepData: $nextStepData,
            );

            $messages[] = ['role' => 'assistant', 'content' => $nextAsk];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            return $this->statusResponder->build(
                $session->fresh(),
                $user,
                $locale,
                pendingReplies: array_values(array_filter(
                    [$wrapUp, $nextAsk],
                    static fn (string $s) => trim($s) !== '',
                )),
            );
        }

        if (OnboardingPhaseResolver::isHardcodedPhase($nextPhase)) {
            return $this->hardcoded->openForStepKey(
                $user,
                $session,
                $messages,
                OnboardingPhaseResolver::hardcodedStepKey($nextPhase),
                $locale,
            );
        }

        if ($nextPhase === OnboardingPhase::PHOTO) {
            $intro = $this->copy->photoIntro($locale);
            $messages[] = ['role' => 'assistant', 'content' => $intro];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $missing,
            ]);

            return $this->statusResponder->build(
                $session->fresh(),
                $user,
                $locale,
                pendingReplies: array_values(array_filter(
                    [$wrapUp, $intro],
                    static fn (string $s) => trim($s) !== '',
                )),
            );
        }

        return $this->statusResponder->build($session, $user, $locale, $wrapUp);
    }

    /**
     * @param  list<int>  $ownTagIds
     * @return list<int>
     */
    private function validateSelection(OwnTagGroup $group, array $ownTagIds): array
    {
        $ownTagIds = array_values(array_unique(array_map('intval', $ownTagIds)));
        $count = count($ownTagIds);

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

        if ($group->selection_mode === OwnTagGroupSelectionMode::Single && $count !== 1) {
            throw new BusinessRuleException(
                "Own-tag group \"{$group->slug}\" requires exactly one selection.",
                ApiErrorCode::ProfileOwnTagsGroupInvalid,
                [
                    'group' => $group->slug,
                    'min' => 1,
                    'max' => 1,
                    'selected' => $count,
                ],
            );
        }

        $tags = OwnTag::query()
            ->whereIn('id', $ownTagIds)
            ->where('is_active', true)
            ->where('group_id', $group->id)
            ->get();

        if ($tags->count() !== $count) {
            throw new BusinessRuleException(
                'One or more own tags are invalid for this appearance question.',
                ApiErrorCode::ProfileOwnTagsInvalid,
            );
        }

        return $ownTagIds;
    }

    /**
     * @param  Collection<int, OwnTagGroup>  $groups
     * @param  array<string, list<int>>  $selected
     */
    private function nextUnansweredGroup(Collection $groups, array $selected): ?OwnTagGroup
    {
        foreach ($groups as $group) {
            $ids = $selected[$group->slug] ?? null;
            if (! is_array($ids) || $ids === []) {
                return $group;
            }
        }

        return null;
    }

    /**
     * @param  array<string, list<int>>  $selected
     * @return list<int>
     */
    private function flattenSelected(array $selected): array
    {
        $ids = [];
        foreach ($selected as $groupIds) {
            if (! is_array($groupIds)) {
                continue;
            }
            foreach ($groupIds as $id) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** @return array<string, mixed> */
    private function progress(AiOnboardingSession $session): array
    {
        $all = is_array($session->hardcoded_progress) ? $session->hardcoded_progress : [];
        $row = $all[OnboardingAppearanceGroupCopy::STEP_KEY] ?? [];

        return is_array($row) ? $row : [];
    }

    /** @param  array<string, mixed>  $data */
    private function saveProgress(AiOnboardingSession $session, array $data): void
    {
        $all = is_array($session->hardcoded_progress) ? $session->hardcoded_progress : [];
        $all[OnboardingAppearanceGroupCopy::STEP_KEY] = array_merge(
            is_array($all[OnboardingAppearanceGroupCopy::STEP_KEY] ?? null)
                ? $all[OnboardingAppearanceGroupCopy::STEP_KEY]
                : [],
            $data,
        );
        $session->update(['hardcoded_progress' => $all]);
        $session->refresh();
    }

    /** @return array<string, mixed>|null */
    private function stepFromSession(AiOnboardingSession $session): ?array
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $fromSnapshot = $this->stepRegistry->findInSnapshot($snapshot, OnboardingAppearanceGroupCopy::STEP_KEY);
        if ($fromSnapshot !== null) {
            return $fromSnapshot;
        }

        return $this->stepRegistry->findByKind($snapshot, AiOnboardingStepKind::OwnTagAppearance->value)
            ?? $this->stepRegistry->findByKey(OnboardingAppearanceGroupCopy::STEP_KEY);
    }

    /**
     * @param  array<string, mixed>|null  $override
     * @param  array{fa: string, en: string}  $fallback
     */
    private function localized(?array $override, array $fallback, string $locale): string
    {
        $preferEn = str_starts_with(strtolower($locale), 'en');
        $fa = trim((string) ($override['fa'] ?? $fallback['fa']));
        $en = trim((string) ($override['en'] ?? $fallback['en']));

        return $preferEn ? ($en !== '' ? $en : $fa) : ($fa !== '' ? $fa : $en);
    }
}
