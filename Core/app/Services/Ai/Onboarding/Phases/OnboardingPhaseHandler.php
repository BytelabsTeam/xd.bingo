<?php

namespace App\Services\Ai\Onboarding\Phases;

use App\Http\Resources\AiOnboardingStatusResource;
use App\Models\AiOnboardingSession;
use App\Models\User;

interface OnboardingPhaseHandler
{
    /**
     * @param  list<array{role: string, content?: string, content_type?: string, photo_url?: string}>  $messages
     */
    public function handle(
        User $user,
        AiOnboardingSession $session,
        array $messages,
        string $userMessage,
        string $locale,
    ): AiOnboardingStatusResource;
}
