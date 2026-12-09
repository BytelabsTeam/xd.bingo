<?php

namespace App\DTO\Verification;

readonly class VerificationSubmitData
{
    public function __construct(
        public string $nationalId,
        public string $birthDate,
    ) {}
}
