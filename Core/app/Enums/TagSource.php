<?php

namespace App\Enums;

enum TagSource: string
{
    case AiOnboarding = 'AiOnboarding';

    /**
     * Tag inferred during onboarding from an answer that did not belong to the
     * tag type the question targeted (e.g. a Habits trait revealed inside a
     * Personality question). Stored under the correct type but flagged here so it
     * is measurable in the Customer 360 dashboard.
     */
    case AiOnboardingCrossTopic = 'AiOnboardingCrossTopic';

    case PhotoAnalysis = 'PhotoAnalysis';
    case BehaviorSynthesis = 'BehaviorSynthesis';

    /**
     * Tag selected by the member from the admin-curated own-tags catalog
     * (profile edit, outside AI onboarding).
     */
    case UserOwn = 'UserOwn';

    /**
     * Whether this source represents a tag captured during the AI onboarding chat
     * (either on-topic or cross-topic).
     */
    public function isOnboardingChat(): bool
    {
        return $this === self::AiOnboarding || $this === self::AiOnboardingCrossTopic;
    }
}
