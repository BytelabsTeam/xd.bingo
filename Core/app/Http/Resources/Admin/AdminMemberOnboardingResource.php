<?php

namespace App\Http\Resources\Admin;

use App\Enums\AiOnboardingSessionStatus;
use App\Models\AiOnboardingSession;
use App\Models\User;
use App\Services\Ai\AiOnboardingService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin User */
class AdminMemberOnboardingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;

        $sessions = $user->relationLoaded('aiOnboardingSessions')
            ? $user->aiOnboardingSessions
            : collect();

        $latestSession = $sessions->sortByDesc('id')->first();

        $statusPayload = app(AiOnboardingService::class)
            ->readOnlyStatus($user)
            ->resolve($request);

        $firstStartedAt = $sessions->min('created_at');

        return [
            'onboarding_completed' => (bool) $user->onboarding_completed,
            'onboarding_tag_restart_used_at' => $user->onboarding_tag_restart_used_at?->toIso8601String(),
            'onboarding_tag_restart_available' => (bool) $user->onboarding_completed
                && $user->onboarding_tag_restart_used_at === null,
            'latest_session' => $latestSession
                ? $this->sessionPayload($latestSession, $statusPayload)
                : null,
            'sessions_summary' => [
                'total' => $sessions->count(),
                'abandoned_count' => $sessions
                    ->where('status', AiOnboardingSessionStatus::Abandoned)
                    ->count(),
                'started_at' => $firstStartedAt?->toIso8601String(),
            ],
        ];
    }

    /** @param  array<string, mixed>  $statusPayload */
    private function sessionPayload(AiOnboardingSession $session, array $statusPayload): array
    {
        return [
            'id' => $session->id,
            'status' => $session->status?->value,
            'kind' => $session->kind?->value,
            'created_at' => $session->created_at?->toIso8601String(),
            'updated_at' => $session->updated_at?->toIso8601String(),
            'missing_requirements' => $statusPayload['missing_requirements'] ?? ($session->missing_requirements ?? []),
            'conversation_phase' => $statusPayload['conversation_phase'] ?? null,
            'nearby_match_estimate' => $session->nearby_match_estimate,
            'pending_location' => is_array($session->pending_location) && $session->pending_location !== []
                ? $session->pending_location
                : null,
            'messages' => $session->messages ?? [],
        ];
    }
}
