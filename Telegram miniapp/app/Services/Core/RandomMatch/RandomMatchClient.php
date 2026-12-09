<?php

namespace App\Services\Core\RandomMatch;

use App\Contracts\Core\RandomMatchClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class RandomMatchClient implements RandomMatchClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function joinRandomMatch(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('POST', '/api/random-match/join', $externalUserId, $payload);
    }

    public function leaveRandomMatch(string $externalUserId): array
    {
        return $this->http->memberRequest('POST', '/api/random-match/leave', $externalUserId);
    }

    public function randomMatchStatus(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/random-match/status', $externalUserId);
    }

    public function revealRandomMatch(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest('POST', '/api/random-match/reveal', $externalUserId, [
            'session_id' => $sessionId,
        ]);
    }
}
