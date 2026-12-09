<?php

namespace App\Services\Verification;

use App\Contracts\Verification\KycProviderInterface;
use App\DTO\Verification\VerificationSubmitData;

class MockKycProvider implements KycProviderInterface
{
    public function verify(VerificationSubmitData $data): bool
    {
        if (! preg_match('/^\d{10}$/', $data->nationalId)) {
            return false;
        }

        return (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $data->birthDate);
    }
}
