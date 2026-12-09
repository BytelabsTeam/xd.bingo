<?php

namespace App\Services\Core\Games;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\GamesClientInterface;

class GamesClient implements GamesClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function catalog(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/games', $externalUserId);
    }

    public function truthOrDareCategories(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/games/truth-or-dare/categories', $externalUserId);
    }

    public function activeGame(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest('GET', "/api/chat/sessions/{$sessionId}/games/active", $externalUserId);
    }

    public function startTruthOrDare(string $externalUserId, int $sessionId, array $payload): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/sessions/{$sessionId}/games/truth-or-dare/start",
            $externalUserId,
            $payload,
        );
    }

    public function truthOrDareAction(string $externalUserId, int $sessionId, array $payload): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/sessions/{$sessionId}/games/truth-or-dare/action",
            $externalUserId,
            $payload,
        );
    }

    public function endTruthOrDare(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/sessions/{$sessionId}/games/truth-or-dare/end",
            $externalUserId,
        );
    }

    public function aiGenerateTruthOrDareQuestion(string $externalUserId, int $sessionId): array
    {
        return $this->http->memberRequest(
            'POST',
            "/api/chat/sessions/{$sessionId}/games/truth-or-dare/ai-generate-question",
            $externalUserId,
        );
    }
}
