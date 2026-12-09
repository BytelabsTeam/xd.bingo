<?php

namespace App\Services\Verification;

use App\Contracts\Verification\KycProviderInterface;
use App\DTO\Verification\VerificationSubmitData;
use App\Enums\VerificationStatus;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Http\Resources\VerificationStatusResource;
use App\Models\User;
use App\Services\Plan\SubscriptionRewardService;
use Illuminate\Support\Facades\Hash;

class VerificationService
{
    public function __construct(
        private readonly KycProviderInterface $kyc,
        private readonly SubscriptionRewardService $lifecycleRewards,
    ) {}

    public function start(User $user): VerificationStatusResource
    {
        if ($user->verification_status === VerificationStatus::Verified) {
            throw new BusinessRuleException(
                'Your account is already verified.',
                ApiErrorCode::VerificationAlreadyVerified,
            );
        }

        $user->update(['verification_rejected_at' => null]);

        return $this->status($user);
    }

    public function submit(User $user, VerificationSubmitData $data): VerificationStatusResource
    {
        if ($user->verification_status === VerificationStatus::Verified) {
            throw new BusinessRuleException(
                'Your account is already verified.',
                ApiErrorCode::VerificationAlreadyVerified,
            );
        }

        if (! $this->kyc->verify($data)) {
            $user->update(['verification_rejected_at' => now()]);

            throw new BusinessRuleException(
                'Verification could not be completed. Please check your details and try again.',
                ApiErrorCode::VerificationFailed,
            );
        }

        $user->update([
            'verification_status' => VerificationStatus::Verified,
            'national_id_hash' => Hash::make($data->nationalId),
            'verification_birth_date' => $data->birthDate,
            'verification_rejected_at' => null,
        ]);

        $user = $user->fresh();
        $this->lifecycleRewards->grantVerification($user);

        return $this->status($user);
    }

    public function status(User $user): VerificationStatusResource
    {
        return new VerificationStatusResource($user);
    }
}
