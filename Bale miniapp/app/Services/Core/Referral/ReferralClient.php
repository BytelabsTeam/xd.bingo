<?php

namespace App\Services\Core\Referral;

use App\Contracts\Core\ReferralClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class ReferralClient implements ReferralClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function referralCode(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/referral/code', $externalUserId);
    }

    public function referralApply(string $externalUserId, string $code): array
    {
        return $this->http->memberRequest('POST', '/api/referral/apply', $externalUserId, ['referral_code' => $code]);
    }

    public function referralInvites(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/referral/invites', $externalUserId);
    }

    public function referralRewardsSummary(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/referral/rewards-summary', $externalUserId);
    }
}
