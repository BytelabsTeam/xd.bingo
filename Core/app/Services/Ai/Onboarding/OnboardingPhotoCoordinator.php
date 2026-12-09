<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\AiOnboardingStepKind;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Models\UserProfilePhoto;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Ai\Onboarding\Support\OnboardingStepProgress;
use App\Services\Profile\ProfilePhotoService;
use Illuminate\Http\UploadedFile;

class OnboardingPhotoCoordinator
{
    /** @var array<string, string> */
    public const REJECTION_REASONS = [
        'no_face_detected' => 'no_face_detected',
    ];

    public function __construct(
        private readonly ProfilePhotoService $photos,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly OnboardingBehaviorSynthesisCoordinator $behaviorSynthesis,
        private readonly OnboardingPromptCopy $copy,
        private readonly OnboardingStepRegistry $stepRegistry,
    ) {}

    /**
     * Soft-accept batch (contract 7.3.0): every file is persisted; face is soft-detected
     * when the gate is on. The first photo with face_detected=true becomes primary;
     * if none have a face, no primary is set. rejected[] stays empty for face misses.
     *
     * @param  list<UploadedFile>  $files
     * @return array{photos: list<UserProfilePhoto>, rejected: list<array{index: int, reason: string, photo_id?: int}>, status: AiOnboardingStatusResource}
     */
    public function uploadBatch(User $user, array $files, bool $setFirstPrimary, string $locale): array
    {
        $files = array_values($files);
        $accepted = [];
        $rejected = [];

        $gateEnabled = $this->requirements->photoAnalysisEnabled();
        $session = $this->findInProgressSession($user);

        foreach ($files as $file) {
            $photo = $this->photos->uploadWithSoftFaceDetect(
                $user,
                $file,
                setPrimary: false,
            );

            if ($session !== null) {
                $messages = $session->messages ?? [];
                $messages[] = [
                    'role' => 'user',
                    'content_type' => 'image',
                    'photo_url' => $this->photos->publicUrl($photo),
                    'content' => '',
                ];
                $session->update(['messages' => $messages]);
            }

            $accepted[] = $photo->fresh();
        }

        if ($accepted !== []) {
            $this->photos->applyAutoPrimaryFromFaces($user);
            $accepted = array_map(
                static fn (UserProfilePhoto $photo): UserProfilePhoto => $photo->fresh(),
                $accepted,
            );
        }

        $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);

        $completedStatus = $this->maybeCompleteAfterAnalysis($user, $session, $locale);
        if ($completedStatus !== null) {
            return [
                'photos' => $accepted,
                'rejected' => $rejected,
                'status' => $completedStatus,
            ];
        }

        if ($accepted !== [] && $session !== null) {
            $this->markPhotoStepAnswered($session);
            $messages = $session->messages ?? [];
            $hasPrimaryFace = $this->photos->hasPrimaryWithFace($user);
            // Soft-accept: never send photoNoFace here — that copy asks for another
            // photo and made clients bounce back to the photo step after match_preview.
            $messages[] = ['role' => 'assistant', 'content' => $gateEnabled && $hasPrimaryFace
                ? $this->copy->photoFaceOk($locale)
                : $this->copy->photoSaved($locale)];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
            ]);
        }

        return [
            'photos' => $accepted,
            'rejected' => $rejected,
            'status' => $this->statusResponder->build($session?->fresh(), $user->fresh(), $locale),
        ];
    }

    /**
     * @return array{photo: UserProfilePhoto, status: AiOnboardingStatusResource}
     */
    public function setPrimary(User $user, UserProfilePhoto $photo, string $locale): array
    {
        $updated = $this->photos->setPrimary($user, $photo);
        $session = $this->findInProgressSession($user);

        $user->refresh()->load(['profilePhotos', 'tags', 'province.country']);

        $completed = $this->maybeCompleteAfterAnalysis($user, $session, $locale);
        if ($completed !== null) {
            return ['photo' => $updated->fresh(), 'status' => $completed];
        }

        if ($session !== null) {
            $gateEnabled = $this->requirements->photoAnalysisEnabled();
            $messages = $session->messages ?? [];
            $faceOk = $updated->face_detected === true || ! $gateEnabled;
            $messages[] = ['role' => 'assistant', 'content' => $faceOk
                ? ($gateEnabled ? $this->copy->photoFaceOk($locale) : $this->copy->photoSaved($locale))
                : $this->copy->photoNoFace($locale)];
            $session->update([
                'messages' => $messages,
                'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
            ]);
        }

        return [
            'photo' => $updated->fresh(),
            'status' => $this->statusResponder->build($session?->fresh(), $user->fresh(), $locale),
        ];
    }

    public function onPhotoAnalyzed(UserProfilePhoto $photo, string $locale): void
    {
        if (! $photo->is_primary) {
            return;
        }

        $user = $photo->user;
        if ($user === null || $user->onboarding_completed) {
            return;
        }

        $session = $this->findInProgressSession($user);
        if ($session === null) {
            return;
        }

        $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);
        $this->maybeCompleteAfterAnalysis($user, $session, $locale);
    }

    public function findInProgressSession(User $user): ?AiOnboardingSession
    {
        return AiOnboardingSession::query()
            ->where('user_id', $user->id)
            ->where('status', AiOnboardingSessionStatus::InProgress)
            ->latest('id')
            ->first();
    }

    private function markPhotoStepAnswered(AiOnboardingSession $session): void
    {
        $snapshot = $this->stepRegistry->resolveStepsFor($session);
        $step = $this->stepRegistry->findByKind($snapshot, AiOnboardingStepKind::Photo->value);
        if ($step === null) {
            return;
        }

        $key = (string) ($step['key'] ?? '');
        if ($key === '' || OnboardingStepProgress::isAnswered($session, $key)) {
            return;
        }

        OnboardingStepProgress::markAnswered($session, $key);
        $session->refresh();
    }

    private function maybeCompleteAfterAnalysis(User $user, ?AiOnboardingSession $session, string $locale): ?AiOnboardingStatusResource
    {
        if ($user->onboarding_completed) {
            return null;
        }

        if ($session === null) {
            return null;
        }

        $missing = $this->requirements->computeMissingRequirements($user, $session);
        if ($missing !== []) {
            return null;
        }

        return $this->behaviorSynthesis->finalizeIfReady($user, $session, $locale);
    }
}
