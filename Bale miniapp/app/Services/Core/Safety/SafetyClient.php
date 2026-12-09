<?php

namespace App\Services\Core\Safety;

use App\Contracts\Core\SafetyClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class SafetyClient implements SafetyClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function safetyBlocks(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/safety/blocks', $externalUserId);
    }

    public function safetyBlock(string $externalUserId, int $userId): array
    {
        return $this->http->memberRequest('POST', '/api/safety/blocks', $externalUserId, [
            'blocked_user_id' => $userId,
        ]);
    }

    public function safetyUnblock(string $externalUserId, int $userId): void
    {
        $this->http->memberRequest('DELETE', "/api/safety/blocks/{$userId}", $externalUserId);
    }
}
