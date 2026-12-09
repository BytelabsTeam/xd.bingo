<?php

namespace App\Contracts\Core;

interface SupportClientInterface
{
    public function resolveSession(string $externalUserId): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function sendMessage(string $externalUserId, array $payload): array;
}
