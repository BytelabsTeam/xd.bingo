<?php

namespace App\Contracts\Core;

interface RandomMatchClientInterface
{
    public function joinRandomMatch(string $externalUserId, array $payload): array;

    public function leaveRandomMatch(string $externalUserId): array;

    public function randomMatchStatus(string $externalUserId): array;

    public function revealRandomMatch(string $externalUserId, int $sessionId): array;
}
