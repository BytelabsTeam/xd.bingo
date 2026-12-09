<?php

namespace App\Services\Core\AiMatch;

use App\Contracts\Core\AiMatchClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class AiMatchClient implements AiMatchClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function aiMatchMeta(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/ai-match/meta', $externalUserId);
    }

    public function aiMatchList(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/ai-match/list', $externalUserId);
    }

    public function aiMatchProfile(string $externalUserId, int $userId): array
    {
        return $this->http->memberRequest('GET', "/api/ai-match/profile/{$userId}", $externalUserId);
    }

    public function aiMatchUnlock(string $externalUserId, int $candidateUserId): array
    {
        return $this->http->memberRequest('POST', '/api/ai-match/unlock', $externalUserId, [
            'candidate_user_id' => $candidateUserId,
        ]);
    }
}
