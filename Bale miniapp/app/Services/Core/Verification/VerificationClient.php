<?php

namespace App\Services\Core\Verification;

use App\Contracts\Core\VerificationClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class VerificationClient implements VerificationClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function verificationStart(string $externalUserId): array
    {
        return $this->http->memberRequest('POST', '/api/verification/start', $externalUserId);
    }

    public function verificationSubmit(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('POST', '/api/verification/submit', $externalUserId, $payload);
    }

    public function verificationStatus(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/verification/status', $externalUserId);
    }
}
