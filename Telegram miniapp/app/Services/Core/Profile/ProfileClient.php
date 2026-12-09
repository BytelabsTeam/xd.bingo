<?php

namespace App\Services\Core\Profile;

use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class ProfileClient implements ProfileClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function getProfile(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/profile', $externalUserId);
    }

    public function getPublicProfile(string $externalUserId, int $userId): array
    {
        return $this->http->memberRequest('GET', "/api/profile/{$userId}", $externalUserId);
    }

    public function updateProfile(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('PUT', '/api/profile', $externalUserId, $payload);
    }

    public function completeOnboarding(string $externalUserId): array
    {
        return $this->http->memberRequest('POST', '/api/profile/complete-onboarding', $externalUserId);
    }

    public function listProvinces(): array
    {
        return $this->http->request('GET', '/api/location/provinces');
    }

    public function listCities(int $provinceId): array
    {
        return $this->http->request('GET', '/api/location/cities', query: ['province_id' => $provinceId]);
    }
}
