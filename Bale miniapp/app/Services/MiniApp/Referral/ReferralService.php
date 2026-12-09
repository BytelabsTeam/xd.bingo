<?php

namespace App\Services\MiniApp\Referral;

use App\Contracts\Core\ReferralClientInterface;

class ReferralService
{
    public function __construct(
        private readonly ReferralClientInterface $referral,
        private readonly ReferralResponseMapper $mapper,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function code(string $externalUserId): array
    {
        $response = $this->referral->referralCode($externalUserId);

        return $this->mapper->mapCode($response);
    }

    /**
     * @return array<string, mixed>
     */
    public function apply(string $externalUserId, string $referralCode): array
    {
        $response = $this->referral->referralApply($externalUserId, strtoupper(trim($referralCode)));

        return $this->mapper->mapCode($response);
    }

    /**
     * @return array{items: array<int, array<string, mixed>>}
     */
    public function invites(string $externalUserId): array
    {
        $response = $this->referral->referralInvites($externalUserId);

        return [
            'items' => $this->mapper->mapInvites($response),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function rewardsSummary(string $externalUserId): array
    {
        $response = $this->referral->referralRewardsSummary($externalUserId);

        return $this->mapper->mapRewardsSummary($response);
    }

    /**
     * Lightweight payload for the profile-hub teaser card.
     *
     * @return array<string, mixed>
     */
    public function hubPreview(string $externalUserId): array
    {
        $code = $this->code($externalUserId);
        $summary = $this->rewardsSummary($externalUserId);

        return [
            'referral_code' => $code['referral_code'] ?? '',
            'share_url' => $code['share_url'] ?? null,
            'share_urls' => $code['share_urls'] ?? [],
            'qualified_count' => $summary['qualified_count'] ?? 0,
            'next_milestone' => $summary['next_milestone'] ?? null,
        ];
    }
}
