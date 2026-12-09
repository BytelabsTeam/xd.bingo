<?php

namespace App\Http\Resources;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\PublicProfileContext;
use App\Enums\TagAssignmentType;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\OnboardingMatchPreviewCoordinator;
use App\Services\Ai\Onboarding\OnboardingProfileTextSynthesisCoordinator;
use App\Services\Ai\Onboarding\Phases\AppearanceOwnTagPhaseHandler;
use App\Services\Ai\Onboarding\Phases\LookingForPhaseHandler;
use App\Services\Ai\Onboarding\Support\OnboardingMessageHelpers;
use App\Services\Ai\Onboarding\Support\OnboardingPhase;
use App\Services\Ai\Onboarding\Support\OnboardingQuickReplies;
use App\Services\Likes\ViewerLikeStatusResolver;
use App\Services\Location\GeocodingDebugRecorder;
use App\Services\Profile\ProfilePhotoService;
use App\Services\Tags\TagAssignmentService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiOnboardingStatusResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var array<string, mixed> $payload */
        $payload = $this->resource;
        $session = $payload['session'] ?? null;
        $user = $payload['user'] ?? null;
        $locale = (string) ($payload['locale'] ?? $request->header('Accept-Language', 'fa'));

        if ($user instanceof User
            && $session !== null
            && $session->status === AiOnboardingSessionStatus::InProgress
            && ($payload['conversation_phase'] ?? null) === OnboardingPhase::MATCH_PREVIEW) {
            app(OnboardingMatchPreviewCoordinator::class)->prepareIfNeeded($user, $session, $locale);
            $session = $session->fresh();
            $payload['session'] = $session;
        }

        $tags = app(TagAssignmentService::class);
        $requirements = app(AiOnboardingRequirementsService::class);

        $conversationPhase = is_string($payload['conversation_phase'] ?? null)
            ? (string) $payload['conversation_phase']
            : null;

        // photo_step_active means "ask for photos NOW" (current phase is photo),
        // not merely "photo exists in the flow snapshot". Platforms that key off this
        // flag must not re-prompt for uploads during match_preview / later steps.
        $photoStepInFlow = $session === null
            ? true
            : $this->isPhotoStepInFlow($session);
        $photoStepActive = $photoStepInFlow && $conversationPhase === OnboardingPhase::PHOTO;
        $photoSkippable = $photoStepActive && $requirements->photoSkippable();
        $photoSkipped = $session?->photo_skipped_at !== null;

        $hasPendingLocation = is_array($session?->pending_location) && $session->pending_location !== [];
        $sessionMessages = is_array($session?->messages) ? $session->messages : [];
        $messageHelpers = app(OnboardingMessageHelpers::class);
        $awaitingLocationConfirmation = $hasPendingLocation
            || (
                $user instanceof User
                && ($user->city_id === null || $user->city_id <= 0)
                && $messageHelpers->lastAssistantLooksLikeLocationConfirm($sessionMessages)
            );

        $lastReply = $payload['last_reply'] ?? null;
        $pendingReplies = is_array($payload['pending_replies'] ?? null)
            ? $payload['pending_replies']
            : [];

        if (
            ! ($payload['completed'] ?? false)
            && ($lastReply === null || trim((string) $lastReply) === '')
        ) {
            $lastAssistant = $messageHelpers->lastAssistantContent($sessionMessages);
            if ($lastAssistant !== '') {
                $lastReply = $lastAssistant;
            }
        }

        if ($pendingReplies === [] && is_string($lastReply) && trim($lastReply) !== '') {
            $lastEntry = $sessionMessages[array_key_last($sessionMessages)] ?? null;
            if (is_array($lastEntry) && ($lastEntry['role'] ?? '') === 'assistant') {
                $pendingReplies = [$lastReply];
            }
        }

        return [
            'session_id' => $session?->id,
            'status' => $session?->status?->value,
            'onboarding_completed' => (bool) ($user?->onboarding_completed ?? false),
            'messages' => $sessionMessages,
            'missing_requirements' => $payload['missing_requirements'] ?? $session?->missing_requirements ?? [],
            'conversation_phase' => $conversationPhase,
            'pending_location' => $hasPendingLocation
                ? $session->pending_location
                : null,
            'nearby_match_estimate' => $session?->nearby_match_estimate,
            'awaiting_location_confirmation' => $awaitingLocationConfirmation,
            'quick_replies' => app(OnboardingQuickReplies::class)->forStatus(
                $awaitingLocationConfirmation,
                $conversationPhase,
                $session,
            ),
            'appearance_selection' => app(AppearanceOwnTagPhaseHandler::class)->selectionPayload(
                $session instanceof AiOnboardingSession ? $session : null,
                $user instanceof User ? $user : null,
                $conversationPhase,
            ),
            'looking_for_options' => app(LookingForPhaseHandler::class)->selectionPayload(
                $session instanceof AiOnboardingSession ? $session : null,
                $user instanceof User ? $user : null,
                $conversationPhase,
            ),
            'last_reply' => is_string($lastReply) && trim($lastReply) !== '' ? $lastReply : null,
            'pending_replies' => array_values(array_filter(
                $pendingReplies,
                static fn ($item) => is_string($item) && trim($item) !== '',
            )),
            'completed' => (bool) ($payload['completed'] ?? false),
            'ai_provider' => app()->environment('production')
                ? null
                : config('nahsenas.ai_provider', 'log'),
            'geocoding_debug' => app(GeocodingDebugRecorder::class)->snapshot(),
            'photos' => $user
                ? UserProfilePhotoResource::collection($user->profilePhotos ?? collect())
                : [],
            'self_text' => $user?->self_text,
            'desired_text' => $user?->desired_text,
            'tags' => $user ? [
                'self' => TagResource::collection($tags->forUserCollectable($user, TagAssignmentType::Self)),
                'desired' => TagResource::collection($tags->forUserCollectable($user, TagAssignmentType::Desired)),
            ] : ['self' => [], 'desired' => []],
            'own_tags' => $user instanceof User && $user->relationLoaded('ownTags')
                ? OwnTagPublicResource::collection($user->ownTags)
                : [],
            'photo_step_active' => $photoStepActive,
            'photo_skippable' => $photoSkippable,
            'photo_skipped' => $photoSkipped,
            'max_photos' => app(ProfilePhotoService::class)->maxPhotos(),
            'primary_face_ready' => $user instanceof User
                ? app(ProfilePhotoService::class)->hasPrimaryWithFace($user)
                : false,
            'session_kind' => $session?->kind?->value ?? AiOnboardingSessionKind::Initial->value,
            'tag_restart_available' => $user instanceof User
                && (bool) $user->onboarding_completed
                && $user->onboarding_tag_restart_used_at === null,
            'profile_text_synthesis_pending' => app(OnboardingProfileTextSynthesisCoordinator::class)->isPending($session),
            'match_preview' => $this->buildMatchPreview($session, $request),
        ];
    }

    /**
     * Match-preview payload: editable estimate + diversified random sample
     * profiles the user reacts to. Null until the user reaches the step.
     *
     * @return array<string, mixed>|null
     */
    private function buildMatchPreview(?object $session, Request $request): ?array
    {
        $feedback = is_array($session?->match_feedback) ? $session->match_feedback : null;
        if ($feedback === null) {
            return null;
        }

        $candidates = is_array($feedback['candidates'] ?? null) ? $feedback['candidates'] : [];
        $orderedIds = [];
        foreach ($candidates as $candidate) {
            $id = (int) ($candidate['user_id'] ?? 0);
            if ($id > 0) {
                $orderedIds[] = $id;
            }
        }

        $users = $orderedIds === []
            ? collect()
            : User::query()
                ->whereIn('id', $orderedIds)
                ->with(['profilePhotos', 'ownTags', 'province.country', 'city'])
                ->get()
                ->keyBy('id');

        $viewer = $request->user();
        $likedMap = $viewer instanceof User
            ? app(ViewerLikeStatusResolver::class)->likedMap($viewer, $orderedIds)
            : [];

        $resolved = [];
        foreach ($orderedIds as $id) {
            $candidate = $users->get($id);
            if ($candidate === null) {
                continue;
            }

            $resolved[] = (new PublicProfileResource(
                $candidate,
                PublicProfileContext::OnboardingMatchPreview,
                null,
                null,
                null,
                $likedMap[$id] ?? false,
            ))->toArray($request);
        }

        $noCandidates = (bool) ($feedback['no_candidates'] ?? false);
        if ($candidates !== [] && $resolved === []) {
            $noCandidates = true;
        }

        return [
            'estimate' => $session?->nearby_match_estimate,
            'candidates' => $resolved,
            'feedback' => [
                'current_index' => (int) ($feedback['current_index'] ?? 0),
                'total' => count($candidates),
                'completed' => (bool) ($feedback['completed'] ?? false),
                'no_candidates' => $noCandidates,
                'entries' => array_values(is_array($feedback['entries'] ?? null) ? $feedback['entries'] : []),
            ],
        ];
    }

    private function isPhotoStepInFlow(object $session): bool
    {
        if (! $session instanceof AiOnboardingSession) {
            return true;
        }

        return app(AiOnboardingRequirementsService::class)->photoRequirementActive($session);
    }
}
