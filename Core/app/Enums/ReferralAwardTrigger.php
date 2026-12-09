<?php

namespace App\Enums;

enum ReferralAwardTrigger: string
{
    case Signup = 'signup';
    case OnboardingStarted = 'onboarding_started';
    case OnboardingCompleted = 'onboarding_completed';

    public function label(): string
    {
        return match ($this) {
            self::Signup => 'Signup',
            self::OnboardingStarted => 'Onboarding started',
            self::OnboardingCompleted => 'Onboarding completed',
        };
    }
}
