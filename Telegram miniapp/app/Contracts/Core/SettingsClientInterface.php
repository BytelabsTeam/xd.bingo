<?php

namespace App\Contracts\Core;

interface SettingsClientInterface
{
    public function settingsGet(string $externalUserId): array;

    public function settingsUpdate(string $externalUserId, array $payload): array;

    public function notificationsList(string $externalUserId): array;

    public function notificationMarkRead(string $externalUserId, int $notificationId): array;
}
