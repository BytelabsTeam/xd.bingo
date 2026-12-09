<?php

namespace App\Contracts\Core;

interface ReferralClientInterface
{
    public function referralCode(string $externalUserId): array;

    public function referralApply(string $externalUserId, string $code): array;

    public function referralInvites(string $externalUserId): array;

    public function referralRewardsSummary(string $externalUserId): array;
}
