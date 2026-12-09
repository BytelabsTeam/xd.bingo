<?php

namespace App\Services\Ai\Onboarding;

use App\Enums\AiOnboardingSessionStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Account\MemberReadModelCacheInvalidator;
use App\Services\Chat\NeverChattedMembersStore;
use App\Services\Miniapp\MiniappBootstrapCacheInvalidator;
use App\Services\Profile\ProfilePhotoService;
use App\Services\Tags\TagAssignmentService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

/**
 * Privileged self-serve full wipe used by POST /api/ai-onboarding/full-restart.
 */
class OnboardingForcedReonboardingCoordinator
{
    public const SELF_SERVE_REASON = 'self_serve_privileged';

    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
        private readonly OnboardingStatusResponder $statusResponder,
        private readonly MemberReadModelCacheInvalidator $memberCaches,
        private readonly NeverChattedMembersStore $neverChatted,
        private readonly ProfilePhotoService $photos,
    ) {}

    /**
     * Wipe profile like first onboarding and abandon sessions, but do not start
     * a chat session — the miniapp runs splash → wizard → POST /start.
     */
    public function forceSelfServe(User $user, string $locale = 'fa'): AiOnboardingStatusResource
    {
        if (! $user->is_admin && ! $user->is_beta) {
            throw new BusinessRuleException(
                'Full re-onboarding is only available for admin or beta accounts.',
                ApiErrorCode::OnboardingFullRestartForbidden,
            );
        }

        if (! $user->onboarding_completed) {
            throw new BusinessRuleException(
                'Initial onboarding must be completed before forcing re-onboarding.',
                ApiErrorCode::OnboardingForcedReonboardingNotCompleted,
            );
        }

        return DB::transaction(function () use ($user, $locale): AiOnboardingStatusResource {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (! $user->onboarding_completed) {
                throw new BusinessRuleException(
                    'Initial onboarding must be completed before forcing re-onboarding.',
                    ApiErrorCode::OnboardingForcedReonboardingNotCompleted,
                );
            }

            AiOnboardingSession::query()
                ->where('user_id', $user->id)
                ->where('status', AiOnboardingSessionStatus::InProgress)
                ->update(['status' => AiOnboardingSessionStatus::Abandoned]);

            $this->tagAssignments->clearAllTags($user);
            $user->ownTags()->detach();
            $this->photos->deleteAllForUser($user);

            $user->update([
                'onboarding_completed' => false,
                'self_text' => null,
                'desired_text' => null,
                'display_name' => null,
                'gender' => null,
                'looking_for' => null,
                'birth_date' => null,
                'province_id' => null,
                'city_id' => null,
                'height' => null,
                'bio' => null,
                'profile_completed' => false,
                'profile_completion_version' => null,
                'onboarding_tag_restart_used_at' => null,
                'admin_forced_reonboarding_at' => now(),
                'admin_forced_reonboarding_reason' => self::SELF_SERVE_REASON,
                'admin_forced_reonboarding_by_id' => $user->id,
            ]);

            $user = $user->fresh(['profilePhotos', 'tags', 'province.country']);
            $this->neverChatted->forget((int) $user->id);
            $this->memberCaches->forgetForUser((int) $user->id);
            app(MiniappBootstrapCacheInvalidator::class)->refreshProfileAndBootstrap($user);

            return $this->statusResponder->build(null, $user, $locale);
        });
    }
}
