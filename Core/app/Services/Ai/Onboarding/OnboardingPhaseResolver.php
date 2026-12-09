<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceGroupCopy;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceOwnTagSupport;

class OnboardingPhaseResolver
{
    public function __construct(
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingMessageHelpers $messageHelpers,
        private readonly OnboardingAppearanceOwnTagSupport $appearanceOwnTags,
    ) {}

    /** @param  list<string>  $missing */
    public function resolve(array $missing, AiOnboardingSession $session, User $user): string
    {
        if ($this->awaitingLocationConfirmation($session, $user, $missing)) {
            return OnboardingPhase::LOCATION_CONFIRM;
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        foreach ($snapshot as $step) {
            $key = (string) ($step['key'] ?? '');
            $kind = (string) ($step['kind'] ?? '');

            if ($key === '' || $kind === '') {
                continue;
            }

            if (! $this->isStepSatisfied($step, $missing, $user, $session)) {
                return $this->phaseTokenForStep($step);
            }
        }

        return OnboardingPhase::CONFIRM;
    }

    /** @param  list<string>  $missing */
    public function resolveWorkPhase(array $missing, AiOnboardingSession $session): string
    {
        if ($this->awaitingLocationConfirmation($session, null, $missing)) {
            return OnboardingPhase::LOCATION_CONFIRM;
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        foreach ($snapshot as $step) {
            $kind = (string) ($step['kind'] ?? '');
            if ($kind === AiOnboardingStepKind::MatchPreview->value) {
                continue;
            }

            if (! $this->isStepSatisfied($step, $missing, null, $session)) {
                return $this->phaseTokenForStep($step);
            }
        }

        return OnboardingPhase::CONFIRM;
    }

    /**
     * @param  list<string>  $missing
     * @return list<string>
     */
    public function activeMissingForPhase(array $missing, string $phase): array
    {
        if ($phase === OnboardingPhase::LOCATION || $phase === OnboardingPhase::LOCATION_CONFIRM) {
            return array_values(array_filter(
                $missing,
                fn (string $key) => in_array($key, ['province_id', 'city_id'], true),
            ));
        }

        if (OnboardingPhase::isBaseDataPhase($phase)) {
            $key = match ($phase) {
                OnboardingPhase::BASE_DATA_DISPLAY_NAME => 'display_name',
                OnboardingPhase::BASE_DATA_GENDER => 'gender',
                OnboardingPhase::BASE_DATA_BIRTH_DATE => 'birth_date',
                default => null,
            };

            return $key !== null && in_array($key, $missing, true) ? [$key] : [];
        }

        if (OnboardingPhase::isLookingForPhase($phase)) {
            return in_array('looking_for', $missing, true) ? ['looking_for'] : [];
        }

        if (OnboardingPhase::isTagPhase($phase)) {
            return in_array($phase, $missing, true) ? [$phase] : [];
        }

        if ($phase === OnboardingPhase::PHOTO) {
            return array_values(array_filter(
                $missing,
                fn (string $key) => in_array($key, ['profile_photo', 'primary_photo', 'primary_photo_face', 'primary_photo_analysis'], true),
            ));
        }

        if ($phase === OnboardingPhase::BEHAVIOR_SYNTHESIS) {
            return [];
        }

        if ($phase === OnboardingPhase::MATCH_PREVIEW) {
            return in_array('match_feedback', $missing, true) ? ['match_feedback'] : [];
        }

        return [];
    }

    /** @param  list<string>  $missing */
    public function hasPhotoRequirements(array $missing): bool
    {
        return in_array('profile_photo', $missing, true)
            || in_array('primary_photo', $missing, true)
            || in_array('primary_photo_face', $missing, true)
            || in_array('primary_photo_analysis', $missing, true);
    }

    /**
     * Soft-accept (7.3.0): any gallery photo satisfies the onboarding photo step,
     * including face_detected=false. Stale missing keys must not bounce the user
     * back to photo after match_preview has started.
     *
     * @param  list<string>  $missing
     */
    private function photoStepSatisfied(array $missing, ?User $user): bool
    {
        if ($user !== null && $user->profilePhotos()->exists()) {
            return true;
        }

        return ! $this->hasPhotoRequirements($missing);
    }

    public static function isHardcodedPhase(string $phase): bool
    {
        return str_starts_with($phase, 'hardcoded:');
    }

    public static function hardcodedStepKey(string $phase): string
    {
        return self::isHardcodedPhase($phase) ? substr($phase, strlen('hardcoded:')) : '';
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  list<string>  $missing
     */
    private function isStepSatisfied(array $step, array $missing, ?User $user, AiOnboardingSession $session): bool
    {
        $kind = (string) ($step['kind'] ?? '');
        $key = (string) ($step['key'] ?? '');

        if ($key !== '' && OnboardingStepProgress::singleQuestionOnly($step) && OnboardingStepProgress::isAnswered($session, $key)) {
            if ($kind !== AiOnboardingStepKind::Photo->value) {
                return true;
            }
        }

        return match ($kind) {
            AiOnboardingStepKind::BaseDataDisplayName->value => ! in_array('display_name', $missing, true),
            AiOnboardingStepKind::BaseDataGender->value => ! in_array('gender', $missing, true),
            AiOnboardingStepKind::BaseDataBirthDate->value => ! in_array('birth_date', $missing, true),
            AiOnboardingStepKind::Location->value => ! in_array('province_id', $missing, true) && ! in_array('city_id', $missing, true),
            AiOnboardingStepKind::LookingFor->value => $user !== null
                ? $user->looking_for !== null
                : ! in_array('looking_for', $missing, true),
            AiOnboardingStepKind::OwnTagAppearance->value => $this->ownTagAppearanceSatisfied($step, $user, $session),
            AiOnboardingStepKind::TagCollection->value => $this->tagCollectionSatisfied($step, $missing, $session),
            AiOnboardingStepKind::HardcodedMessage->value => $this->hardcodedSatisfied($step, $session),
            AiOnboardingStepKind::MatchPreview->value => ! in_array('match_feedback', $missing, true),
            AiOnboardingStepKind::Photo->value => $this->photoStepSatisfied($missing, $user),
            AiOnboardingStepKind::BehaviorSynthesis->value => true,
            AiOnboardingStepKind::Confirm->value => true,
            default => true,
        };
    }

    /** @param  array<string, mixed>  $step */
    private function ownTagAppearanceSatisfied(array $step, ?User $user, AiOnboardingSession $session): bool
    {
        $key = (string) ($step['key'] ?? OnboardingAppearanceGroupCopy::STEP_KEY);
        if ($key !== '' && OnboardingStepProgress::isAnswered($session, $key)) {
            return true;
        }

        if ($user === null) {
            return false;
        }

        return $this->appearanceOwnTags->profileAppearanceComplete($user);
    }

    /**
     * @param  array<string, mixed>  $step
     * @param  list<string>  $missing
     */
    private function tagCollectionSatisfied(array $step, array $missing, AiOnboardingSession $session): bool
    {
        $key = (string) ($step['key'] ?? '');
        if ($key !== '' && OnboardingStepProgress::isAnswered($session, $key)) {
            return true;
        }

        $tagTypes = $step['tag_types'] ?? [];
        if (is_array($tagTypes) && $tagTypes !== []) {
            $assignment = (string) ($step['assignment_type'] ?? 'self');
            $prefix = $assignment === TagAssignmentType::Desired->value ? 'desired_tags_' : 'self_tags_';
            foreach ($tagTypes as $type) {
                if (in_array($prefix.$type, $missing, true)) {
                    return false;
                }
            }

            return true;
        }

        return ! in_array((string) ($step['key'] ?? ''), $missing, true);
    }

    /** @param  array<string, mixed>  $step */
    private function hardcodedSatisfied(array $step, AiOnboardingSession $session): bool
    {
        $key = (string) ($step['key'] ?? '');
        $progress = $session->hardcoded_progress ?? [];
        $messages = $step['hardcoded_messages'] ?? [];

        if (! is_array($messages) || $messages === []) {
            return ($progress[$key]['completed'] ?? false) === true;
        }

        return ($progress[$key]['completed'] ?? false) === true;
    }

    /** @param  array<string, mixed>  $step */
    private function phaseTokenForStep(array $step): string
    {
        $kind = (string) ($step['kind'] ?? '');
        $key = (string) ($step['key'] ?? '');

        return match ($kind) {
            AiOnboardingStepKind::BaseDataDisplayName->value => OnboardingPhase::BASE_DATA_DISPLAY_NAME,
            AiOnboardingStepKind::BaseDataGender->value => OnboardingPhase::BASE_DATA_GENDER,
            AiOnboardingStepKind::BaseDataBirthDate->value => OnboardingPhase::BASE_DATA_BIRTH_DATE,
            AiOnboardingStepKind::Location->value => OnboardingPhase::LOCATION,
            AiOnboardingStepKind::LookingFor->value => OnboardingPhase::LOOKING_FOR,
            AiOnboardingStepKind::OwnTagAppearance->value => OnboardingPhase::OWN_TAG_APPEARANCE,
            AiOnboardingStepKind::TagCollection->value => $key,
            AiOnboardingStepKind::MatchPreview->value => OnboardingPhase::MATCH_PREVIEW,
            AiOnboardingStepKind::Photo->value => OnboardingPhase::PHOTO,
            AiOnboardingStepKind::BehaviorSynthesis->value => OnboardingPhase::BEHAVIOR_SYNTHESIS,
            AiOnboardingStepKind::HardcodedMessage->value => 'hardcoded:'.$key,
            AiOnboardingStepKind::Confirm->value => OnboardingPhase::CONFIRM,
            default => OnboardingPhase::CONFIRM,
        };
    }

    /** @param  list<string>  $missing */
    private function awaitingLocationConfirmation(
        AiOnboardingSession $session,
        ?User $user,
        array $missing,
    ): bool {
        if ($user !== null && $user->city_id !== null && $user->city_id > 0) {
            return false;
        }

        $pending = $session->pending_location ?? [];
        if (is_array($pending) && $pending !== []) {
            return true;
        }

        if (in_array('city_id', $missing, true) || in_array('province_id', $missing, true)) {
            $messages = is_array($session->messages) ? $session->messages : [];

            return $this->messageHelpers->lastAssistantLooksLikeLocationConfirm($messages);
        }

        return false;
    }
}
