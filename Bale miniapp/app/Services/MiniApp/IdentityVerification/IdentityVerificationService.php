<?php

namespace App\Services\MiniApp\IdentityVerification;

use App\Contracts\Core\VerificationClientInterface;
use App\Services\MiniApp\Support\MemberResponseMapper;

class IdentityVerificationService
{
    public function __construct(
        private readonly VerificationClientInterface $verification,
        private readonly MemberResponseMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function kycVerify(string $externalUserId, array $payload): array
    {
        $submitPayload = [
            'national_code' => (string) ($payload['national_code'] ?? ''),
            'birth_year' => (int) ($payload['birth_year'] ?? 0),
            'birth_month' => (int) ($payload['birth_month'] ?? 0),
            'birth_day' => (int) ($payload['birth_day'] ?? 0),
        ];

        $response = $this->verification->verificationSubmit($externalUserId, $submitPayload);

        return $this->mapper->mapKycVerify($response);
    }
}
