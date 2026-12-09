<?php

namespace App\Services\Ai;

use App\Enums\AiOnboardingStepKind;
use App\Enums\ProductSettingKey;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Profile\ProfilePhotoService;
use App\Services\Settings\ProductSettingsService;
use App\Services\Tags\TagAssignmentService;

class AiOnboardingRequirementsService
{
    /** @var array<string, int> */
    public const DEFAULT_MIN_TAGS_PER_TYPE = [
        'Appearance' => 1,
        'Personality' => 1,
        'Habits' => 1,
        'Lifestyle' => 1,
        'Interests' => 1,
        'Values' => 1,
    ];

    /** @var list<string> */
    public const DEFAULT_FIXED_QUESTIONS = [
        'display_name',
        'gender',
        'birth_date',
        'province_id',
        'city_id',
    ];

    public function __construct(
        private readonly ProfilePhotoService $photos,
        private readonly TagAssignmentService $tagAssignments,
        private readonly ProductSettingsService $settings,
        private readonly OnboardingStepRegistry $stepRegistry,
    ) {}

    /** @return list<string> */
    public function computeMissingRequirements(User $user, ?AiOnboardingSession $session = null): array
    {
        $missing = [];
        $fixed = $this->resolvedFixedQuestions();

        if (in_array('display_name', $fixed, true)
            && ($user->display_name === null || trim((string) $user->display_name) === '')) {
            $missing[] = 'display_name';
        }
        if (in_array('gender', $fixed, true) && $user->gender === null) {
            $missing[] = 'gender';
        }
        if (in_array('birth_date', $fixed, true) && $user->birth_date === null) {
            $missing[] = 'birth_date';
        }
        if (in_array('province_id', $fixed, true) && ($user->province_id === null || $user->province_id <= 0)) {
            $missing[] = 'province_id';
        }
        if (in_array('city_id', $fixed, true) && ($user->city_id === null || $user->city_id <= 0)) {
            $missing[] = 'city_id';
        }

        if ($this->lookingForStepActive($session) && $user->looking_for === null) {
            $missing[] = 'looking_for';
        }

        if ($this->photoRequirementActive($session)) {
            // Contract 7.3.0: at least one gallery photo is required; face is not
            // required to complete onboarding (primary may be empty until later).
            if ($user->profilePhotos()->count() < 1) {
                $missing[] = 'profile_photo';
            }
        }

        $minTags = $this->resolvedMinTagsPerType();
        $skipTokens = $this->resolveSkipTagTokens($session);

        foreach (TagType::collectableCases() as $type) {
            $selfToken = "self_tags_{$type->value}";
            if (! in_array($selfToken, $skipTokens, true)) {
                $selfRequired = $this->requiredTagCount(TagAssignmentType::Self, $type, $minTags);
                if ($selfRequired > 0) {
                    $selfCount = $this->tagAssignments->forUser($user, TagAssignmentType::Self)
                        ->where('type', $type)->count();
                    if ($selfCount < $selfRequired) {
                        $missing[] = $selfToken;
                    }
                }
            }

            $desiredToken = "desired_tags_{$type->value}";
            if (! in_array($desiredToken, $skipTokens, true)) {
                $desiredRequired = $this->requiredTagCount(TagAssignmentType::Desired, $type, $minTags);
                if ($desiredRequired > 0) {
                    $desiredCount = $this->tagAssignments->forUser($user, TagAssignmentType::Desired)
                        ->where('type', $type)->count();
                    if ($desiredCount < $desiredRequired) {
                        $missing[] = $desiredToken;
                    }
                }
            }
        }

        if ($this->matchPreviewStepActive($session) && ! $this->matchFeedbackComplete($session)) {
            $missing[] = 'match_feedback';
        }

        return $missing;
    }

    /**
     * The looking_for step gates completion when present in the resolved flow.
     */
    public function lookingForStepActive(?AiOnboardingSession $session): bool
    {
        if ($session === null) {
            // Outside an active session, only gate when the live flow still includes the step.
            foreach ($this->stepRegistry->mergedSteps() as $step) {
                if (($step['kind'] ?? null) === AiOnboardingStepKind::LookingFor->value
                    && ($step['enabled'] ?? true) !== false) {
                    return true;
                }
            }

            return false;
        }

        foreach ($this->stepRegistry->resolveStepsFor($session) as $step) {
            if (($step['kind'] ?? null) === AiOnboardingStepKind::LookingFor->value) {
                return true;
            }
        }

        return false;
    }

    /**
     * The match-preview step is gating when present in the resolved flow.
     */
    public function matchPreviewStepActive(?AiOnboardingSession $session): bool
    {
        if ($session === null) {
            return false;
        }

        foreach ($this->stepRegistry->resolveStepsFor($session) as $step) {
            if (($step['kind'] ?? null) === AiOnboardingStepKind::MatchPreview->value) {
                return true;
            }
        }

        return false;
    }

    public function matchFeedbackComplete(?AiOnboardingSession $session): bool
    {
        $feedback = $session?->match_feedback;

        return is_array($feedback) && ($feedback['completed'] ?? false) === true;
    }

    public function matchPreviewCandidateCount(?AiOnboardingSession $session): int
    {
        if ($session !== null) {
            foreach ($this->stepRegistry->resolveStepsFor($session) as $step) {
                if (($step['kind'] ?? null) === AiOnboardingStepKind::MatchPreview->value) {
                    $count = (int) ($step['extraction_config']['candidate_count'] ?? 0);
                    if ($count > 0) {
                        return $count;
                    }
                }
            }
        }

        return 3;
    }

    /** @return array{self: array<string, int>, desired: array<string, int>, behavior: int, is_complete: bool, gaps: list<string>} */
    public function computeTagCoverage(User $user): array
    {
        $self = [];
        $desired = [];

        foreach (TagType::collectableCases() as $type) {
            $self[$type->value] = $this->tagAssignments->forUser($user, TagAssignmentType::Self)
                ->where('type', $type)->count();
            $desired[$type->value] = $this->tagAssignments->forUser($user, TagAssignmentType::Desired)
                ->where('type', $type)->count();
        }

        $behavior = $this->tagAssignments->forUser($user, TagAssignmentType::Self)
            ->where('type', TagType::Behavior)->count();

        $gaps = $this->collectableTagGaps($user);

        return [
            'self' => $self,
            'desired' => $desired,
            'behavior' => $behavior,
            'is_complete' => $gaps === [],
            'gaps' => $gaps,
        ];
    }

    /** @return list<string> */
    public function collectableTagGaps(User $user): array
    {
        $gaps = [];
        $minTags = $this->resolvedMinTagsPerType();

        foreach (TagType::collectableCases() as $type) {
            $selfRequired = $this->requiredTagCount(TagAssignmentType::Self, $type, $minTags);
            if ($selfRequired > 0) {
                $selfCount = $this->tagAssignments->forUser($user, TagAssignmentType::Self)
                    ->where('type', $type)->count();
                if ($selfCount < $selfRequired) {
                    $gaps[] = "self_tags_{$type->value}";
                }
            }

            $desiredRequired = $this->requiredTagCount(TagAssignmentType::Desired, $type, $minTags);
            if ($desiredRequired > 0) {
                $desiredCount = $this->tagAssignments->forUser($user, TagAssignmentType::Desired)
                    ->where('type', $type)->count();
                if ($desiredCount < $desiredRequired) {
                    $gaps[] = "desired_tags_{$type->value}";
                }
            }
        }

        return $gaps;
    }

    /** @return array<string, int> */
    public function resolvedMinTagsPerType(): array
    {
        $configured = $this->settings->getArray(ProductSettingKey::AiOnboardingMinTagsPerType);

        if ($configured === []) {
            return self::DEFAULT_MIN_TAGS_PER_TYPE;
        }

        $merged = array_merge(self::DEFAULT_MIN_TAGS_PER_TYPE, $configured);
        $hasCollectableRequirement = false;

        foreach (TagType::collectableCases() as $type) {
            if (($merged[$type->value] ?? 0) > 0) {
                $hasCollectableRequirement = true;
                break;
            }
        }

        return $hasCollectableRequirement ? $merged : self::DEFAULT_MIN_TAGS_PER_TYPE;
    }

    /** @return list<string> */
    public function resolvedFixedQuestions(): array
    {
        $configured = $this->settings->getArray(ProductSettingKey::AiOnboardingFixedQuestions);

        return $configured !== [] ? $configured : self::DEFAULT_FIXED_QUESTIONS;
    }

    public function allSelfTagRequirementsMet(User $user): bool
    {
        $minTags = $this->resolvedMinTagsPerType();

        foreach (TagType::collectableCases() as $type) {
            $required = $this->requiredTagCount(TagAssignmentType::Self, $type, $minTags);
            if ($required <= 0) {
                continue;
            }

            $selfCount = $this->tagAssignments->forUser($user, TagAssignmentType::Self)
                ->where('type', $type)->count();

            if ($selfCount < $required) {
                return false;
            }
        }

        return true;
    }

    public function allDesiredTagRequirementsMet(User $user): bool
    {
        $minTags = $this->resolvedMinTagsPerType();

        foreach (TagType::collectableCases() as $type) {
            $required = $this->requiredTagCount(TagAssignmentType::Desired, $type, $minTags);
            if ($required <= 0) {
                continue;
            }

            $desiredCount = $this->tagAssignments->forUser($user, TagAssignmentType::Desired)
                ->where('type', $type)->count();

            if ($desiredCount < $required) {
                return false;
            }
        }

        return true;
    }

    /**
     * Self Appearance is collected via chat tag_collection (no longer from photo vision).
     *
     * @param  array<string, int>  $minTags
     */
    public function requiredTagCount(TagAssignmentType $assignment, TagType $type, array $minTags): int
    {
        return (int) ($minTags[$type->value] ?? 0);
    }

    public function photoSkippable(): bool
    {
        // Contract 7.3.0: photo step is never skippable (admin toggle is a no-op).
        return false;
    }

    /**
     * Ops kill-switch for the MediaPipe face gate. When disabled, uploads are stored
     * without face detection. When enabled (default), sync face detection is required.
     * Appearance Self tags are never extracted from photos.
     */
    public function photoAnalysisEnabled(): bool
    {
        return (bool) $this->settings->get(ProductSettingKey::AiOnboardingPhotoAnalysisEnabled, true);
    }

    /**
     * Returns tag type tokens to skip in missing-requirements computation.
     *
     * A token is skipped when:
     * (a) It belongs to a type not covered by any TagCollection step in the flow
     * (b) It belongs to a multi-type block that has already been answered this session
     *
     * @return list<string>
     */
    private function resolveSkipTagTokens(?AiOnboardingSession $session): array
    {
        if ($session === null) {
            return [];
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        $coveredSelf = [];
        $coveredDesired = [];
        $answeredTokens = [];
        $progress = $session->hardcoded_progress ?? [];
        $hasOwnTagAppearance = false;

        foreach ($snapshot as $step) {
            if (($step['kind'] ?? '') === AiOnboardingStepKind::OwnTagAppearance->value) {
                $hasOwnTagAppearance = true;
            }

            if (($step['kind'] ?? '') !== AiOnboardingStepKind::TagCollection->value) {
                continue;
            }

            $tagTypes = $step['tag_types'] ?? [];
            $assignment = (string) ($step['assignment_type'] ?? '');
            $isDesired = $assignment === TagAssignmentType::Desired->value;

            if (! is_array($tagTypes) || $tagTypes === []) {
                continue;
            }

            foreach ($tagTypes as $type) {
                if ($isDesired) {
                    $coveredDesired[] = (string) $type;
                } else {
                    $coveredSelf[] = (string) $type;
                }
            }

            $key = (string) ($step['key'] ?? '');
            if (($progress[$key]['answered'] ?? false) === true) {
                $prefix = $isDesired ? 'desired_tags_' : 'self_tags_';
                foreach ($tagTypes as $type) {
                    $answeredTokens[] = $prefix.(string) $type;
                }
            }
        }

        if ($coveredSelf === [] && $coveredDesired === []) {
            $skip = array_values(array_unique($answeredTokens));
            if ($hasOwnTagAppearance) {
                $skip[] = 'self_tags_'.TagType::Appearance->value;
            }

            return array_values(array_unique($skip));
        }

        $coveredSelf = array_unique($coveredSelf);
        $coveredDesired = array_unique($coveredDesired);

        $skipTokens = [];
        foreach (TagType::collectableCases() as $type) {
            if (! in_array($type->value, $coveredSelf, true)) {
                $skipTokens[] = "self_tags_{$type->value}";
            }
            if (! in_array($type->value, $coveredDesired, true)) {
                $skipTokens[] = "desired_tags_{$type->value}";
            }
        }

        if ($hasOwnTagAppearance) {
            $skipTokens[] = 'self_tags_'.TagType::Appearance->value;
        }

        return array_values(array_unique(array_merge($skipTokens, $answeredTokens)));
    }

    /**
     * Photo requirement is active when the photo step is in the resolved flow
     * and the user has not skipped it.
     */
    public function photoRequirementActive(?AiOnboardingSession $session): bool
    {
        if ($session === null) {
            return true;
        }

        if ($session->photo_skipped_at !== null) {
            return false;
        }

        foreach ($this->stepRegistry->resolveStepsFor($session) as $step) {
            if (($step['kind'] ?? null) === AiOnboardingStepKind::Photo->value) {
                return true;
            }
        }

        return false;
    }
}
