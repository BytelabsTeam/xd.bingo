<?php

namespace App\Contracts\Core;

interface ProfileClientInterface
{
    public function getProfile(string $externalUserId): array;

    public function getPublicProfile(string $externalUserId, int $userId): array;

    public function updateProfile(string $externalUserId, array $payload): array;

    public function completeOnboarding(string $externalUserId): array;

    public function listProvinces(): array;

    public function listCities(int $provinceId): array;
}
