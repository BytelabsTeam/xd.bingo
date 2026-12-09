<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingSessionKind;
use App\Enums\AiOnboardingSessionStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Ai\AiOnboardingRequirementsService;
use App\Services\Ai\Onboarding\Support\OnboardingPromptCopy;
use App\Services\Chat\NeverChattedMembersStore;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Tags\TagAssignmentService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class OnboardingRestartCoordinator
{
    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingPromptCopy $copy,
        private readonly AiOnboardingRequirementsService $requirements,
        private readonly OnboardingMessageOrchestrator $orchestrator,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
        private readonly NeverChattedMembersStore $neverChatted,
    ) {}

    public function restart(User $user, string $locale, bool $selfServe = true): AiOnboardingStatusResource
    {
        if (! $user->onboarding_completed) {
            throw new BusinessRuleException(
                'Initial onboarding must be completed before restarting tags.',
                ApiErrorCode::OnboardingTagRestartNotCompleted,
            );
        }

        if ($selfServe && $user->onboarding_tag_restart_used_at !== null) {
            throw new BusinessRuleException(
                'Tag restart is not available for this account.',
                ApiErrorCode::OnboardingTagRestartNotAvailable,
            );
        }

        return DB::transaction(function () use ($user, $locale, $selfServe): AiOnboardingStatusResource {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $user->onboarding_completed) {
                throw new BusinessRuleException(
                    'Initial onboarding must be completed before restarting tags.',
                    ApiErrorCode::OnboardingTagRestartNotCompleted,
                );
            }

            if ($selfServe && $user->onboarding_tag_restart_used_at !== null) {
                throw new BusinessRuleException(
                    'Tag restart is not available for this account.',
                    ApiErrorCode::OnboardingTagRestartNotAvailable,
                );
            }

            AiOnboardingSession::query()
                ->where('user_id', $user->id)
                ->where('status', AiOnboardingSessionStatus::InProgress)
                ->update(['status' => AiOnboardingSessionStatus::Abandoned]);

            $this->tagAssignments->clearOnboardingDerivedTags($user);

            $updates = ['onboarding_completed' => false];
            if ($selfServe) {
                $updates['onboarding_tag_restart_used_at'] = now();
            }

            $user->update($updates);
            $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

            $this->neverChatted->forget((int) $user->id);

            $opening = $this->copy->tagRestartOpening($user, $locale);

            $session = AiOnboardingSession::query()->create([
                'user_id' => $user->id,
                'status' => AiOnboardingSessionStatus::InProgress,
                'kind' => AiOnboardingSessionKind::TagRestart,
                'messages' => [
                    [
                        'role' => 'assistant',
                        'content' => $opening,
                    ],
                ],
                'missing_requirements' => [],
                'steps_snapshot' => null,
            ]);

            $session->update([
                'missing_requirements' => $this->requirements->computeMissingRequirements($user, $session),
            ]);

            $session = $session->fresh();
            $messages = is_array($session->messages) ? $session->messages : [];

            $this->orchestrator->emitCurrentPhaseOpening($user, $session, $messages, $locale);

            $session = $session->fresh();
            $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);

            $this->memberCaches->forgetForUser((int) $user->id);
            app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

            $built = $this->statusResponder->build($session, $user, $locale, $opening);
            $payload = $built->resource;
            $pending = is_array($payload['pending_replies'] ?? null) ? $payload['pending_replies'] : [];
            $lastReply = $payload['last_reply'] ?? null;

            if ($pending !== [] || (is_string($lastReply) && trim($lastReply) !== '')) {
                return $built;
            }

            $messages = is_array($session->messages) ? $session->messages : [];
            $lastEntry = $messages[array_key_last($messages)] ?? null;
            if (is_array($lastEntry) && ($lastEntry['role'] ?? '') === 'assistant') {
                return $this->statusResponder->build(
                    $session,
                    $user,
                    $locale,
                    trim((string) ($lastEntry['content'] ?? '')),
                );
            }

            return $built;
        });
    }

    public function allowTagRestart(User $user): User
    {
        $user->update(['onboarding_tag_restart_used_at' => null]);
        $this->memberCaches->forgetForUser((int) $user->id);
        $fresh = $user->fresh() ?? $user;
        app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($fresh);

        return $fresh;
    }
}
