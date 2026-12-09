<?php

namespace App\Contracts\Core;

interface GamesClientInterface
{
    public function catalog(string $externalUserId): array;

    public function truthOrDareCategories(string $externalUserId): array;

    public function activeGame(string $externalUserId, int $sessionId): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function startTruthOrDare(string $externalUserId, int $sessionId, array $payload): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function truthOrDareAction(string $externalUserId, int $sessionId, array $payload): array;

    public function endTruthOrDare(string $externalUserId, int $sessionId): array;

    public function aiGenerateTruthOrDareQuestion(string $externalUserId, int $sessionId): array;
}
