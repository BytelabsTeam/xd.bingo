<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Enums\AiOnboardingStepKind;
use App\Enums\Gender;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Support\DisplayName;
use Carbon\CarbonImmutable;

class BaseDataPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingPromptCopy $copy,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
    ) {}

    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource {
        $phase = $this->currentPhase($user, $session);

        if ($phase === null) {
            $session->update(['messages' => $messages, 'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session)]);

            return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale);
        }

        $trimmed = trim($userMessage);

        return match ($phase) {
            OnboardingPhase::BASE_DATA_DISPLAY_NAME => $this->handleDisplayName($user, $session, $messages, $trimmed, $locale),
            OnboardingPhase::BASE_DATA_GENDER => $this->handleGender($user, $session, $messages, $trimmed, $locale),
            OnboardingPhase::BASE_DATA_BIRTH_DATE => $this->handleBirthDate($user, $session, $messages, $trimmed, $locale),
            default => $this->statusResponder->build($session, $user, $locale),
        };
    }

    public function askCurrent(User $user, AiOnboardingSession $session, array $messages, string $locale): AiOnboardingStatusResource
    {
        $phase = $this->currentPhase($user, $session);
        if ($phase === null) {
            $session->update(['messages' => $messages, 'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session)]);

            return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale);
        }

        $question = $this->questionFor($phase, $locale);

        $messages[] = ['role' => 'assistant', 'content' => $question];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale, $question);
    }

    /** @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages */
    private function handleDisplayName(User $user, AiOnboardingSession $session, array $messages, string $input, string $locale): AiOnboardingStatusResource
    {
        if (! DisplayName::isValid($input, DisplayName::MAX_LENGTH_ONBOARDING)) {
            return $this->handleInvalid($user, $session, $messages, $this->copy->displayNameInvalid($locale), $locale, OnboardingPhase::BASE_DATA_DISPLAY_NAME);
        }

        $user->update(['display_name' => $input]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $user->refresh();
        app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

        return $this->advanceAfter($user, $session, $messages, $locale, ack: $input);
    }

    /** @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages */
    private function handleGender(User $user, AiOnboardingSession $session, array $messages, string $input, string $locale): AiOnboardingStatusResource
    {
        $gender = $this->parseGender($input);

        if ($gender === null) {
            return $this->handleInvalid($user, $session, $messages, $this->copy->genderNotUnderstood($locale), $locale, OnboardingPhase::BASE_DATA_GENDER);
        }

        $user->update(['gender' => $gender]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $user->refresh();
        app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

        return $this->advanceAfter($user, $session, $messages, $locale);
    }

    /** @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages */
    private function handleBirthDate(User $user, AiOnboardingSession $session, array $messages, string $input, string $locale): AiOnboardingStatusResource
    {
        $date = $this->parseBirthDate($input);

        if ($date === null) {
            return $this->handleInvalid($user, $session, $messages, $this->copy->birthDateInvalid($locale), $locale, OnboardingPhase::BASE_DATA_BIRTH_DATE);
        }

        $user->update(['birth_date' => $date->toDateString()]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $user->refresh();
        app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

        return $this->advanceAfter($user, $session, $messages, $locale);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    private function handleInvalid(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $errorCopy,
        string $locale,
        string $phase,
    ): AiOnboardingStatusResource {
        $step = $this->stepForPhase($session, $phase);
        if ($step === null || ! OnboardingStepProgress::singleQuestionOnly($step)) {
            return $this->reply($session, $user, $messages, $errorCopy, $locale);
        }

        OnboardingStepProgress::markAnswered($session, (string) $step['key']);
        $session->refresh();

        $nextReply = $this->replyForNextPhase($user, $session, $locale);
        $reply = trim($errorCopy.' '.$nextReply);

        $messages[] = ['role' => 'assistant', 'content' => $reply];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale, $reply);
    }

    /** @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages */
    private function advanceAfter(User $user, AiOnboardingSession $session, array $messages, string $locale, ?string $ack = null): AiOnboardingStatusResource
    {
        $reply = $this->replyForNextPhase($user, $session, $locale, $ack);

        $messages[] = ['role' => 'assistant', 'content' => $reply];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale, $reply);
    }

    private function replyForNextPhase(User $user, AiOnboardingSession $session, string $locale, ?string $ack = null): string
    {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $nextPhase = $this->phaseResolver->resolve($missing, $session, $user);

        $reply = match (true) {
            OnboardingPhase::isBaseDataPhase($nextPhase) => $this->questionFor($nextPhase, $locale),
            $nextPhase === OnboardingPhase::LOCATION => $this->copy->transitionToLocation($locale),
            default => $this->copy->transitionToLocation($locale),
        };

        if ($ack !== null) {
            $reply = ($locale === 'fa' ? "خوشحالم می‌بینمت {$ack}! " : "Nice to meet you, {$ack}! ").$reply;
        }

        return $reply;
    }

    /** @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages */
    private function reply(AiOnboardingSession $session, User $user, array $messages, string $message, string $locale): AiOnboardingStatusResource
    {
        $messages[] = ['role' => 'assistant', 'content' => $message];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale, $message);
    }

    private function currentPhase(User $user, ?AiOnboardingSession $session = null): ?string
    {
        $snapshot = $session !== null
            ? $this->stepRegistry->resolveStepsFor($session)
            : [];

        if ($user->display_name === null
            && $this->requirementActive('display_name')
            && ! OnboardingStepProgress::isSingleQuestionExhausted($snapshot, $session, 'base_data_display_name')) {
            return OnboardingPhase::BASE_DATA_DISPLAY_NAME;
        }
        if ($user->gender === null
            && $this->requirementActive('gender')
            && ! OnboardingStepProgress::isSingleQuestionExhausted($snapshot, $session, 'base_data_gender')) {
            return OnboardingPhase::BASE_DATA_GENDER;
        }
        if ($user->birth_date === null
            && $this->requirementActive('birth_date')
            && ! OnboardingStepProgress::isSingleQuestionExhausted($snapshot, $session, 'base_data_birth_date')) {
            return OnboardingPhase::BASE_DATA_BIRTH_DATE;
        }

        return null;
    }

    private function requirementActive(string $key): bool
    {
        return in_array($key, $this->requirements->resolvedFixedQuestions(), true);
    }

    private function questionFor(string $phase, string $locale): string
    {
        return match ($phase) {
            OnboardingPhase::BASE_DATA_DISPLAY_NAME => $this->copy->askDisplayName($locale),
            OnboardingPhase::BASE_DATA_GENDER => $this->copy->askGender($locale),
            OnboardingPhase::BASE_DATA_BIRTH_DATE => $this->copy->askBirthDate($locale),
            default => '',
        };
    }

    /** @return array<string, mixed>|null */
    private function stepForPhase(AiOnboardingSession $session, string $phase): ?array
    {
        $kind = match ($phase) {
            OnboardingPhase::BASE_DATA_DISPLAY_NAME => AiOnboardingStepKind::BaseDataDisplayName->value,
            OnboardingPhase::BASE_DATA_GENDER => AiOnboardingStepKind::BaseDataGender->value,
            OnboardingPhase::BASE_DATA_BIRTH_DATE => AiOnboardingStepKind::BaseDataBirthDate->value,
            default => null,
        };

        if ($kind === null) {
            return null;
        }

        $snapshot = $this->stepRegistry->resolveStepsFor($session);

        return $this->stepRegistry->findByKind($snapshot, $kind);
    }

    private function parseGender(string $input): ?Gender
    {
        $direct = Gender::tryFrom($input);
        if ($direct !== null) {
            return $direct;
        }

        $normalized = mb_strtolower(trim($input));

        return match ($normalized) {
            'male', 'm', 'man', 'مرد', 'پسر', 'آقا' => Gender::Male,
            'female', 'f', 'woman', 'زن', 'دختر', 'خانم' => Gender::Female,
            'other', 'o', 'nonbinary', 'non-binary', 'غیر', 'دیگر' => Gender::Other,
            default => null,
        };
    }

    private function parseBirthDate(string $input): ?CarbonImmutable
    {
        $trimmed = trim($input);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed)) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $trimmed);
        } catch (\Throwable) {
            return null;
        }

        if ($date === false || $date === null) {
            return null;
        }

        if ($date->isFuture() || $date->isToday()) {
            return null;
        }

        $minAge = 16;
        if ($date->diffInYears(now()) < $minAge) {
            return null;
        }

        if ($date->year < 1900) {
            return null;
        }

        return $date;
    }
}
