<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Enums\AiOnboardingStepKind;
use App\Enums\LookingFor;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingLookingForCopy;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;

class LookingForPhaseHandler implements OnboardingPhaseHandler
{
    public function __construct(
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
    ) {}

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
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
     */
    public function handleSelection(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
        ?string $lookingFor,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        if (! OnboardingPhase::isLookingForPhase($phase)) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        if ($user->looking_for !== null) {
            OnboardingStepProgress::markAnswered($session, OnboardingLookingForCopy::STEP_KEY);
            $session->refresh();

            return $this->statusResponder->build($session, $user, $locale);
        }

        $step = $this->stepFromSession($session);
        $parsed = $this->parseLookingFor($lookingFor);

        if ($parsed === null) {
            $invalid = OnboardingLookingForCopy::localize(
                is_array($step['prompts']['error'] ?? null) ? $step['prompts']['error'] : null,
                OnboardingLookingForCopy::invalid(),
                $locale,
            );
            $ask = OnboardingLookingForCopy::localize(
                is_array($step['prompts']['ask'] ?? null) ? $step['prompts']['ask'] : null,
                OnboardingLookingForCopy::ask(),
                $locale,
            );
            $messages[] = ['role' => 'assistant', 'content' => $invalid];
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

        $user->update(['looking_for' => $parsed]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $user->refresh();
        app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

        OnboardingStepProgress::markAnswered($session, OnboardingLookingForCopy::STEP_KEY, $parsed->value);
        $session->refresh();

        // Empty assistant content — orchestrator chains the next phase opening.
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        return $this->statusResponder->build($session->fresh(), $user->fresh(), $locale);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function askOpening(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $locale,
    ): AiOnboardingStatusResource {
        $missing = $this->requirements->computeMissingRequirements($user, $session);
        $phase = $this->phaseResolver->resolve($missing, $session, $user);

        if (! OnboardingPhase::isLookingForPhase($phase)) {
            return $this->statusResponder->build($session, $user, $locale);
        }

        if ($user->looking_for !== null) {
            OnboardingStepProgress::markAnswered($session, OnboardingLookingForCopy::STEP_KEY);
            $session->refresh();

            return $this->statusResponder->build($session, $user, $locale);
        }

        $step = $this->stepFromSession($session);
        $ask = OnboardingLookingForCopy::localize(
            is_array($step['prompts']['ask'] ?? null) ? $step['prompts']['ask'] : null,
            OnboardingLookingForCopy::ask(),
            $locale,
        );

        $messages[] = ['role' => 'assistant', 'content' => $ask];
        $session->update([
            'messages' => $messages,
            'missing_requirements' => $missing,
        ]);

        return $this->statusResponder->build(
            $session->fresh(),
            $user,
            $locale,
            pendingReplies: [$ask],
        );
    }

    /**
     * @return array{
     *     selection_mode: string,
     *     min_selections: int,
     *     max_selections: int,
     *     free_text_allowed: bool,
     *     options: list<array{id: string, label: string}>
     * }|null
     */
    public function selectionPayload(
        ?AiOnboardingSession $session,
        ?User $user,
        ?string $conversationPhase,
    ): ?array {
        if ($session === null || $user === null || ! OnboardingPhase::isLookingForPhase((string) $conversationPhase)) {
            return null;
        }

        if ($user->looking_for !== null || OnboardingStepProgress::isAnswered($session, OnboardingLookingForCopy::STEP_KEY)) {
            return null;
        }

        $locale = app()->getLocale();
        if (! in_array($locale, ['fa', 'en'], true)) {
            $locale = 'fa';
        }

        // Prefer Accept-Language via request when available.
        $header = request()?->header('Accept-Language');
        if (is_string($header) && $header !== '') {
            $locale = str_starts_with(strtolower($header), 'en') ? 'en' : 'fa';
        }

        return OnboardingLookingForCopy::optionsPayload($locale);
    }

    private function parseLookingFor(?string $value): ?LookingFor
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);
        if ($trimmed === '') {
            return null;
        }

        return LookingFor::tryFrom($trimmed);
    }

    /**
     * @return array<string, mixed>
     */
    private function stepFromSession(AiOnboardingSession $session): array
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $step = $this->stepRegistry->findInSnapshot($snapshot, OnboardingLookingForCopy::STEP_KEY)
            ?? $this->stepRegistry->findByKey(OnboardingLookingForCopy::STEP_KEY)
            ?? $this->stepRegistry->findByKind($snapshot, AiOnboardingStepKind::LookingFor->value);

        return is_array($step) ? $step : [
            'key' => OnboardingLookingForCopy::STEP_KEY,
            'kind' => AiOnboardingStepKind::LookingFor->value,
            'prompts' => [
                'ask' => OnboardingLookingForCopy::ask(),
                'error' => OnboardingLookingForCopy::invalid(),
            ],
        ];
    }
}
