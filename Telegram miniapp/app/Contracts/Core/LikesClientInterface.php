<?php

namespace App\Contracts\Core;

interface LikesClientInterface
{
    /**
     * @return array<string, mixed>
     */
    public function sendLike(string $externalUserId, int $userId): array;
}
