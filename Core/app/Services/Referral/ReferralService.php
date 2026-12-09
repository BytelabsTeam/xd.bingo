<?php

namespace App\Services\Referral;

use App\DTO\Referral\ApplyReferralCodeData;
use App\Enums\ReferralStatus;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Http\Resources\ReferralCodeResource;
use App\Http\Resources\ReferralInviteResource;
use App\Http\Resources\ReferralRewardsSummaryResource;
use App\Models\User;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ReferralService
{
    private const GRACE_DAYS = 7;

    public function __construct(
        private readonly ReferralQualificationService $referralQualification,
        private readonly ReferralMilestoneService $milestones,
    ) {}

    public function getCode(User $user): ReferralCodeResource
    {
        return new ReferralCodeResource($user);
    }

    public function apply(User $user, ApplyReferralCodeData $data): ReferralCodeResource
    {
        if ($user->referred_by_id !== null) {
            throw new BusinessRuleException(
                'You have already applied a referral code.',
                ApiErrorCode::ReferralAlreadyApplied,
            );
        }

        $referrer = User::query()->where('referral_code', strtoupper($data->referralCode))->first();

        if (! $referrer) {
            throw new BusinessRuleException(
                'This referral code is not valid.',
                ApiErrorCode::ReferralInvalidCode,
            );
        }

        if ((int) $referrer->id === (int) $user->id) {
            throw new BusinessRuleException(
                'You cannot use your own referral code.',
                ApiErrorCode::ReferralSelfReferral,
            );
        }

        if ($user->created_at->diffInDays(now()) > self::GRACE_DAYS) {
            throw new BusinessRuleException(
                'The referral grace period has expired.',
                ApiErrorCode::ReferralGraceExpired,
            );
        }

        $user->update([
            'referred_by_id' => $referrer->id,
            'referral_status' => ReferralStatus::Invited,
        ]);

        $user = $user->fresh();
        $this->referralQualification->evaluateForUser($user);

        return new ReferralCodeResource($user);
    }

    public function listInvites(User $referrer): AnonymousResourceCollection
    {
        $invites = User::query()
            ->where('referred_by_id', $referrer->id)
            ->orderByDesc('created_at')
            ->get();

        return ReferralInviteResource::collection($invites);
    }

    public function rewardsSummary(User $referrer): ReferralRewardsSummaryResource
    {
        return new ReferralRewardsSummaryResource($this->milestones->summary($referrer));
    }

    public function attachOnRegister(User $user, ?string $referralCode): void
    {
        if ($referralCode === null || $referralCode === '') {
            return;
        }

        try {
            $this->apply($user, new ApplyReferralCodeData($referralCode));
        } catch (BusinessRuleException) {
            // invalid code at signup is ignored per product policy
        }
    }
}
