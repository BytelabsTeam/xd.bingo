<?php

namespace App\Contracts\Core;

interface SafetyClientInterface
{
    public function safetyBlocks(string $externalUserId): array;

    public function safetyBlock(string $externalUserId, int $userId): array;

    public function safetyUnblock(string $externalUserId, int $userId): void;
}
