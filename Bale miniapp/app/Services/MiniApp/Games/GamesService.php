<?php

namespace App\Services\MiniApp\Games;

use App\Contracts\Core\GamesClientInterface;
use App\Contracts\Core\TruthOrDareMatchClientInterface;

class GamesService
{
    public function __construct(
        private readonly GamesClientInterface $games,
        private readonly TruthOrDareMatchClientInterface $truthOrDareMatch,
    ) {}

    public function catalog(string $externalUserId): array
    {
        return $this->games->catalog($externalUserId);
    }

    public function truthOrDareCategories(string $externalUserId): array
    {
        return $this->games->truthOrDareCategories($externalUserId);
    }

    public function activeGame(string $externalUserId, int $sessionId): array
    {
        return $this->games->activeGame($externalUserId, $sessionId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function startTruthOrDare(string $externalUserId, int $sessionId, array $payload): array
    {
        return $this->games->startTruthOrDare($externalUserId, $sessionId, $payload);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function truthOrDareAction(string $externalUserId, int $sessionId, array $payload): array
    {
        return $this->games->truthOrDareAction($externalUserId, $sessionId, $payload);
    }

    public function endTruthOrDare(string $externalUserId, int $sessionId): array
    {
        return $this->games->endTruthOrDare($externalUserId, $sessionId);
    }

    public function aiGenerateTruthOrDareQuestion(string $externalUserId, int $sessionId): array
    {
        return $this->games->aiGenerateTruthOrDareQuestion($externalUserId, $sessionId);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function joinTruthOrDareMatch(string $externalUserId, array $payload): array
    {
        return $this->truthOrDareMatch->join($externalUserId, $payload);
    }

    public function leaveTruthOrDareMatch(string $externalUserId): array
    {
        return $this->truthOrDareMatch->leave($externalUserId);
    }

    public function truthOrDareMatchStatus(string $externalUserId): array
    {
        return $this->truthOrDareMatch->status($externalUserId);
    }
}
