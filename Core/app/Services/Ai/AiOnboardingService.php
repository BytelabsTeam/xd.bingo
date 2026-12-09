<?php

namespace App\Services\Ai;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\LookingFor;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Ai\Onboarding\OnboardingBehaviorSynthesisCoordinator;
use App\Services\Ai\Onboarding\OnboardingCollectableTagExtractionCoordinator;
use App\Services\Ai\Onboarding\OnboardingForcedReonboardingCoordinator;
use App\Services\Ai\Onboarding\OnboardingMatchPreviewCoordinator;
use App\Services\Ai\Onboarding\OnboardingMessageOrchestrator;
use App\Services\Ai\Onboarding\OnboardingPhaseResolver;
use App\Services\Ai\Onboarding\OnboardingPhotoCoordinator;
use App\Services\Ai\Onboarding\OnboardingRestartCoordinator;
use App\Services\Ai\Onboarding\OnboardingStatusResponder;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\OnboardingTurnCompleter;
use App\Services\Ai\Onboarding\Phases\BaseDataPhaseHandler;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Referral\ReferralQualificationService;
use App\Support\ApiErrorCode;
use Illuminate\Http\UploadedFile;

class AiOnboardingService
{
    public function __construct(
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly AiOnboardingCompletionService $completion,
        private readonly OnboardingMessageOrchestrator $orchestrator,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingPhotoCoordinator $photoCoordinator,
        private readonly OnboardingRestartCoordinator $restartCoordinator,
        private readonly OnboardingForcedReonboardingCoordinator $forcedReonboardingCoordinator,
        private readonly BaseDataPhaseHandler $baseDataHandler,
        private readonly OnboardingPromptCopy $copy,
        private readonly OnboardingCollectableTagExtractionCoordinator $collectableTagExtraction,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingBehaviorSynthesisCoordinator $behaviorSynthesis,
        private readonly OnboardingMatchPreviewCoordinator $matchPreview,
        private readonly OnboardingPhaseResolver $phaseResolver,
        private readonly OnboardingMessageHelpers $messageHelpers,
        private readonly OnboardingTurnCompleter $turnCompleter,
        private readonly ReferralQualificationService $referralQualification,
    ) {}

    public function start(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        if ($user->onboarding_completed) {
            return $this->status($user, $locale);
        }

        AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->update(['status' => AiOnboardingSessionStatus::Abandoned]);

        $session = AiOnboardingSession::query()->create([
            'user_id' => $user->id,
            'status' => AiOnboardingSessionStatus::InProgress,
            'kind' => AiOnboardingSessionKind::Initial,
            'messages' => [
                [
                    'role' => 'assistant',
                    'content' => $this->copy->opening($user, $locale),
                ],
            ],
            'missing_requirements' => [],
            'steps_snapshot' => null,
        ]);

        $session->update([
            'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
        ]);

        $this->referralQualification->evaluateForUser($user->fresh());

        // If we still need basic data, ask the next basic question explicitly.
        if ($user->display_name === null || $user->gender === null || $user->birth_date === null) {
            $messages = $session->messages ?? [];

            return $this->baseDataHandler->askCurrent($user, $session, $messages, $locale);
        }

        return $this->statusResponder->build($session, $user, $locale, $this->copy->opening($user, $locale));
    }

    public function restart(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        return $this->restartCoordinator->restart($user, $locale, selfServe: true);
    }

    public function restartForAdmin(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        return $this->restartCoordinator->restart($user, $locale, selfServe: false);
    }

    public function allowTagRestart(User $user): User
    {
        return $this->restartCoordinator->allowTagRestart($user);
    }

    public function fullRestart(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        return $this->forcedReonboardingCoordinator->forceSelfServe($user, $locale);
    }

    /**
     * @param  list<int>|null  $ownTagIds
     */
    public function sendMessage(
        User $user,
        string $message,
        string $locale = 'fa',
        ?array $ownTagIds = null,
        ?string $lookingFor = null,
    ): AiOnboardingStatusResource {
        if ($user->onboarding_completed) {
            throw new BusinessRuleException(
                'Onboarding is already completed.',
                ApiErrorCode::OnboardingAlreadyCompleted,
            );
        }

        // Auth may hydrate a stale MemberAuthUserCache snapshot; always resolve phase from DB.
        $user = $user->fresh(['profilePhotos', 'tags', 'ownTags', 'province.country']) ?? $user;

        $session = $this->activeSession($user);
        $messages = $session->messages ?? [];

        $content = trim($message);
        if ($content === '' && is_array($ownTagIds) && $ownTagIds !== []) {
            $content = '·';
        }
        if ($content === '' && is_string($lookingFor) && trim($lookingFor) !== '') {
            $parsed = LookingFor::tryFrom(trim($lookingFor));
            $content = $parsed !== null ? $parsed->label($locale) : trim($lookingFor);
        }

        $messages[] = ['role' => 'user', 'content' => $content];

        $session->update(['messages' => $messages]);
        $session = $session->fresh();

        $transcriptSnapshot = $this->messageHelpers->freezeTranscript($messages);

        $this->turnCompleter->processUserTurn($user, $session, $messages, $content, $locale, $ownTagIds, $lookingFor);

        $session = $session->fresh();
        if ($session !== null && $session->status === AiOnboardingSessionStatus::InProgress) {
            $user = $user->fresh(['profilePhotos', 'tags', 'ownTags', 'province.country']);

            $completed = $this->behaviorSynthesis->drainIfNeeded($user, $session, $locale);
            if ($completed !== null) {
                return $completed;
            }

            $session = $session->fresh();
            $missing = $this->requirements->computeMissingRequirements($user, $session);
            $phase = $this->phaseResolver->resolve($missing, $session, $user);

            if ($phase === OnboardingPhase::MATCH_PREVIEW && ! is_array($session->match_feedback)) {
                $conversation = $session->messages ?? $messages;
                $this->matchPreview->prepareIfNeeded($user, $session, $locale);
                $session = $session->fresh();

                return $this->turnCompleter->buildFromTranscript(
                    $user,
                    $session,
                    $locale,
                    $transcriptSnapshot,
                );
            }
        }

        return $this->turnCompleter->buildFromTranscript(
            $user,
            $session,
            $locale,
            $transcriptSnapshot,
        );
    }

    public function status(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        if ($user->onboarding_completed) {
            return $this->statusResponder->build($session, $user, $locale, completed: true);
        }

        if ($session !== null
            && $session->status === AiOnboardingSessionStatus::InProgress) {
            $this->matchPreview->prepareIfNeeded($user, $session, $locale);
            $session = $session->fresh();
            $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);

            $completed = $this->behaviorSynthesis->drainIfNeeded($user, $session, $locale);
            if ($completed !== null) {
                return $completed;
            }

            $session = $session->fresh();
            $opened = $this->turnCompleter->recoverStuckSession($user, $session, $locale);
            if ($opened !== null) {
                return $opened;
            }

            $session = $session->fresh();
        }

        return $this->statusResponder->build($session, $user, $locale);
    }

    public function submitMatchFeedback(
        User $user,
        int $candidateId,
        bool $liked,
        string $reason,
        string $locale = 'fa',
    ): AiOnboardingStatusResource {
        if ($user->onboarding_completed) {
            throw new BusinessRuleException(
                'Onboarding is already completed.',
                ApiErrorCode::OnboardingAlreadyCompleted,
            );
        }

        $session = $this->activeSession($user);

        // Make sure the sample list exists before recording a reaction against it.
        $this->matchPreview->prepareIfNeeded($user, $session, $locale);
        $session = $session->fresh();

        $status = $this->matchPreview->submitFeedback($user, $session, $candidateId, $liked, $reason, $locale);

        // Feedback may have satisfied the last gate before behavior synthesis/completion.
        $session = $session->fresh();
        if ($session !== null && $session->status === AiOnboardingSessionStatus::InProgress) {
            $completed = $this->behaviorSynthesis->drainIfNeeded($user->fresh(), $session, $locale);
            if ($completed !== null) {
                return $completed;
            }
        }

        return $status;
    }

    /**
     * Read-only onboarding snapshot for admin surfaces (no auto-complete or job dispatch).
     */
    public function readOnlyStatus(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->latest('id')
            ->first();

        return $this->statusResponder->build(
            $session,
            $user,
            $locale,
            completed: (bool) $user->onboarding_completed,
        );
    }

    /**
     * @param  list<UploadedFile>|UploadedFile  $files
     * @return array{photos: list<UserProfilePhoto>, rejected: list<array{index: int, reason: string, photo_id?: int}>, status: AiOnboardingStatusResource}
     */
    public function uploadPhotos(User $user, array|UploadedFile $files, bool $setFirstPrimary, string $locale = 'fa'): array
    {
        if ($user->onboarding_completed) {
            throw new BusinessRuleException(
                'Onboarding is already completed.',
                ApiErrorCode::OnboardingAlreadyCompleted,
            );
        }

        $this->assertPhotoAllowedForSession($user);

        $list = is_array($files) ? array_values($files) : [$files];

        return $this->photoCoordinator->uploadBatch($user, $list, $setFirstPrimary, $locale);
    }

    /**
     * Legacy single-photo upload used by older tests/clients.
     *
     * @return array{photo: UserProfilePhoto, status: AiOnboardingStatusResource}
     */
    public function uploadPhoto(User $user, UploadedFile $file, bool $setPrimary, string $locale = 'fa'): array
    {
        $batch = $this->uploadPhotos($user, [$file], setFirstPrimary: true, locale: $locale);

        $photo = $batch['photos'][0] ?? null;
        if ($photo === null) {
            throw new BusinessRuleException(
                'No face was detected in the photo. Please try another photo.',
                ApiErrorCode::OnboardingPhotoFaceMissing,
            );
        }

        return [
            'photo' => $photo,
            'status' => $batch['status'],
        ];
    }

    /**
     * @return array{photo: UserProfilePhoto, status: AiOnboardingStatusResource}
     */
    public function setPrimaryPhoto(User $user, UserProfilePhoto $photo, string $locale = 'fa'): array
    {
        if ($user->onboarding_completed) {
            throw new BusinessRuleException(
                'Onboarding is already completed.',
                ApiErrorCode::OnboardingAlreadyCompleted,
            );
        }

        $this->assertPhotoAllowedForSession($user);

        return $this->photoCoordinator->setPrimary($user, $photo, $locale);
    }

    public function tryComplete(User $user, ?AiOnboardingSession $session = null, string $locale = 'fa'): AiOnboardingStatusResource
    {
        $session ??= AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->latest('id')
            ->first();

        $missing = $this->requirements->computeMissingRequirements($user, $session);

        if ($session !== null) {
            $completed = $this->behaviorSynthesis->drainIfNeeded($user, $session, $locale);
            if ($completed !== null) {
                return $completed;
            }

            $user = $user->fresh(['profilePhotos', 'tags', 'ownTags', 'province.country']);
            $session = $session->fresh();
            $missing = $this->requirements->computeMissingRequirements($user, $session);
        }

        if ($missing !== []) {
            throw new BusinessRuleException(
                'Some profile requirements are still missing.',
                ApiErrorCode::OnboardingRequirementsNotMet,
            );
        }

        if ($session !== null) {
            $completed = $this->behaviorSynthesis->finalizeIfReady($user, $session, $locale);
            if ($completed !== null) {
                return $completed;
            }
        }

        $user = $this->completion->complete($user, $session);

        if ($session !== null) {
            $session->update([
                'status' => AiOnboardingSessionStatus::Completed,
                'missing_requirements' => [],
            ]);
        }

        return $this->statusResponder->build($session?->fresh(), $user, $locale, completed: true);
    }

    public function onPhotoAnalyzed(UserProfilePhoto $photo, string $locale = 'fa'): void
    {
        $this->photoCoordinator->onPhotoAnalyzed($photo, $locale);
    }

    public function skipPhoto(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        throw new BusinessRuleException(
            'The photo step cannot be skipped.',
            ApiErrorCode::OnboardingPhotoNotSkippable,
        );
    }

    /** @return list<string> */
    public function computeMissingRequirements(User $user, ?AiOnboardingSession $session = null): array
    {
        return $this->requirements->computeMissingRequirements($user, $session);
    }

    /** @return array{self: array<string, int>, desired: array<string, int>, behavior: int, is_complete: bool, gaps: list<string>} */
    public function computeTagCoverage(User $user): array
    {
        return $this->requirements->computeTagCoverage($user);
    }

    /** @return list<string> */
    public function computeTagMissingRequirements(User $user): array
    {
        return array_values(array_filter(
            $this->computeMissingRequirements($user),
            fn (string $key) => str_starts_with($key, 'self_tags_') || str_starts_with($key, 'desired_tags_'),
        ));
    }

    public function repairCollectableTagsFromLatestSession(User $user, string $locale = 'fa'): void
    {
        $this->collectableTagExtraction->forceBackfillForUser($user, $locale);
    }

    private function activeSession(User $user): AiOnboardingSession
    {
        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->latest('id')
            ->first();

        if ($session === null) {
            throw new BusinessRuleException(
                'Please start onboarding first.',
                ApiErrorCode::OnboardingNoSession,
            );
        }

        return $session;
    }

    public function assertPhotoAllowedForActiveSession(User $user): void
    {
        $this->assertPhotoAllowedForSession($user);
    }

    private function assertPhotoAllowedForSession(User $user): void
    {
        $session = AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->latest('id')
            ->first();

        if ($session !== null && $session->kind === AiOnboardingSessionKind::TagRestart) {
            throw new BusinessRuleException(
                'The photo step is not active right now.',
                ApiErrorCode::OnboardingPhotoNotActive,
            );
        }
    }
}
