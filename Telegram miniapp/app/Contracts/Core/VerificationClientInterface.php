<?php

namespace App\Contracts\Core;

interface VerificationClientInterface
{
    public function verificationStart(string $externalUserId): array;

    public function verificationSubmit(string $externalUserId, array $payload): array;

    public function verificationStatus(string $externalUserId): array;
}
