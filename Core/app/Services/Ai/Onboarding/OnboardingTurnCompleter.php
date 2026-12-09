<?php

namespace App\Services\Ai\Onboarding;

use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\Onboarding\Phases\LocationPhaseHandler;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;

/**
 * Guarantees every onboarding user turn ends with assistant copy the client can show.
 * Builds pending_replies from the persisted transcript diff — not handler payload fields.
 */
class OnboardingTurnCompleter
{
    private const MAX_OPENING_ATTEMPTS = 6;

    public function __construct(
        private readonly OnboardingMessageOrchestrator $orchestrator,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingMessageHelpers $messageHelpers,
        private readonly LocationPhaseHandler $location,
    ) {}

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $transcriptAtTurnStart  Includes the new user message.
     * @param  list<int>|null  $ownTagIds
     */
    public function processUserTurn(
        User $user,
        AiOnboardingSession $session,
        array $transcriptAtTurnStart,
        string $userMessage,
        string $locale,
        ?array $ownTagIds = null,
        ?string $lookingFor = null,
    ): AiOnboardingStatusResource {
        $snapshot = $this->messageHelpers->freezeTranscript($transcriptAtTurnStart);

        if ($this->messageHelpers->isLocationConfirmationReply($session, $transcriptAtTurnStart, $userMessage)) {
            $this->location->handleConfirmation(
                $user,
                $session,
                $transcriptAtTurnStart,
                $userMessage,
                $locale,
            );
        } else {
            $this->orchestrator->dispatch(
                $user,
                $session,
                $transcriptAtTurnStart,
                $userMessage,
                $locale,
                $ownTagIds,
                $lookingFor,
            );
        }

        $this->ensureAssistantMessages($user, $session, $snapshot, $locale);

        return $this->buildFromTranscript($user, $session, $locale, $snapshot);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $transcriptAtTurnStart
     */
    public function buildFromTranscript(
        User $user,
        AiOnboardingSession $session,
        string $locale,
        array $transcriptAtTurnStart,
    ): AiOnboardingStatusResource {
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);
        $session = $session->fresh();
        $messages = is_array($session->messages) ? $session->messages : [];

        $pending = $this->messageHelpers->pendingAssistantReplies($transcriptAtTurnStart, $messages);

        if ($pending !== []) {
            return $this->statusResponder->build($session, $user, $locale, pendingReplies: $pending);
        }

        $lastEntry = $messages[array_key_last($messages)] ?? null;
        if (
            is_array($lastEntry)
            && ($lastEntry['role'] ?? '') === 'assistant'
            && trim((string) ($lastEntry['content'] ?? '')) !== ''
        ) {
            $lastReply = trim((string) $lastEntry['content']);

            return $this->statusResponder->build($session, $user, $locale, $lastReply);
        }

        return $this->statusResponder->build($session, $user, $locale);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $transcriptAtTurnStart
     */
    private function ensureAssistantMessages(
        User $user,
        AiOnboardingSession $session,
        array $transcriptAtTurnStart,
        string $locale,
    ): void {
        for ($attempt = 0; $attempt < self::MAX_OPENING_ATTEMPTS; $attempt++) {
            $session = $session->fresh();
            $messages = is_array($session->messages) ? $session->messages : [];

            if ($this->messageHelpers->pendingAssistantReplies($transcriptAtTurnStart, $messages) !== []) {
                return;
            }

            $this->orchestrator->emitCurrentPhaseOpening($user, $session, $messages, $locale);
        }
    }

    /**
     * Recover sessions whose transcript ends on a user turn with no assistant follow-up.
     */
    public function recoverStuckSession(
        User $user,
        AiOnboardingSession $session,
        string $locale,
    ): ?AiOnboardingStatusResource {
        $messages = is_array($session->messages) ? $session->messages : [];
        if ($messages === []) {
            return null;
        }

        $last = $messages[array_key_last($messages)] ?? null;
        if (! is_array($last) || ($last['role'] ?? '') !== 'user') {
            return null;
        }

        $snapshot = $this->messageHelpers->freezeTranscript($messages);

        $this->ensureAssistantMessages($user, $session, $snapshot, $locale);

        $built = $this->buildFromTranscript($user, $session, $locale, $snapshot);
        $payload = $built->resource;
        $pending = is_array($payload['pending_replies'] ?? null) ? $payload['pending_replies'] : [];
        $lastReply = $payload['last_reply'] ?? null;

        if ($pending !== [] || (is_string($lastReply) && trim($lastReply) !== '')) {
            return $built;
        }

        $session = $session->fresh();
        $afterMessages = is_array($session->messages) ? $session->messages : [];
        if (count($afterMessages) > count($messages)) {
            return $this->buildFromTranscript($user, $session, $locale, $snapshot);
        }

        return null;
    }
}
