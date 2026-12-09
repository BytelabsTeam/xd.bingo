<?php

namespace App\Contracts\Core;

interface TruthOrDareMatchClientInterface
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function join(string $externalUserId, array $payload): array;

    public function leave(string $externalUserId): array;

    public function status(string $externalUserId): array;
}
