<?php

namespace App\Services\Core\Support;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\SupportClientInterface;

class SupportClient implements SupportClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function resolveSession(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/support/session', $externalUserId);
    }

    public function sendMessage(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('POST', '/api/support/messages', $externalUserId, $payload);
    }
}
