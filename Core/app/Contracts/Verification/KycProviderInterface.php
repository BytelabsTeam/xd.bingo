<?php

namespace App\Contracts\Verification;

use App\DTO\Verification\VerificationSubmitData;

interface KycProviderInterface
{
    public function verify(VerificationSubmitData $data): bool;
}
