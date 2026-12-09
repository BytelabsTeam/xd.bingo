<?php

namespace App\Services\Core\Games;

use App\Contracts\Core\CoreHttpClientInterface;
use App\Contracts\Core\TruthOrDareMatchClientInterface;

class TruthOrDareMatchClient implements TruthOrDareMatchClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function join(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('POST', '/api/truth-or-dare-match/join', $externalUserId, $payload);
    }

    public function leave(string $externalUserId): array
    {
        return $this->http->memberRequest('POST', '/api/truth-or-dare-match/leave', $externalUserId);
    }

    public function status(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/truth-or-dare-match/status', $externalUserId);
    }
}
