<?php

namespace App\Services\Core\Settings;

use App\Contracts\Core\SettingsClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class SettingsClient implements SettingsClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function settingsGet(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/settings', $externalUserId);
    }

    public function settingsUpdate(string $externalUserId, array $payload): array
    {
        return $this->http->memberRequest('PUT', '/api/settings', $externalUserId, $payload);
    }

    public function notificationsList(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/notifications', $externalUserId);
    }

    public function notificationMarkRead(string $externalUserId, int $notificationId): array
    {
        return $this->http->memberRequest('POST', "/api/notifications/{$notificationId}/read", $externalUserId);
    }
}
