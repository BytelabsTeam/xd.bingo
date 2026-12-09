<?php

namespace App\Services\Profile;

use App\Exceptions\BusinessRuleException;
use App\Models\User;
use App\Support\ApiErrorCode;

/**
 * Central gate: social actions require a primary gallery photo with a detected face.
 */
class PrimaryFaceGate
{
    public function __construct(
        private readonly ProfilePhotoService $photos,
    ) {}

    public function isReady(User $user): bool
    {
        return $this->photos->hasPrimaryWithFace($user);
    }

    public function assertReady(User $user): void
    {
        // Gate applies after onboarding is complete (mini-app social surfaces).
        if (! $user->onboarding_completed) {
            return;
        }

        if ($this->isReady($user)) {
            return;
        }

        throw new BusinessRuleException(
            'A primary profile photo with a detectable face is required before this action.',
            ApiErrorCode::ProfilePrimaryFaceRequired,
        );
    }
}
