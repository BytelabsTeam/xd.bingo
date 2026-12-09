<?php

namespace App\DTO\Referral;

readonly class ApplyReferralCodeData
{
    public function __construct(
        public string $referralCode,
    ) {}
}
