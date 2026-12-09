<?php

namespace App\Contracts\Core;

interface AiMatchClientInterface
{
    public function aiMatchMeta(string $externalUserId): array;

    public function aiMatchList(string $externalUserId): array;

    public function aiMatchProfile(string $externalUserId, int $userId): array;

    public function aiMatchUnlock(string $externalUserId, int $candidateUserId): array;
}
