<?php

namespace App\Services\Core\Account;

use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;
use App\DTO\Integration\IntegrationMemberSyncData;
use App\Enums\Platform;

class AccountClient implements AccountClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function me(string $externalUserId, ?IntegrationMemberSyncData $sync = null): array
    {
        return $this->http->memberRequest('GET', '/api/account/me', $externalUserId, sync: $sync);
    }

    public function setActivePlatform(string $externalUserId): array
    {
        return $this->http->memberRequest('PUT', '/api/account/active-platform', $externalUserId, [
            'platform' => Platform::Telegram->value,
        ]);
    }

    public function platformSync(string $externalUserId, IntegrationMemberSyncData $sync): array
    {
        return $this->http->request('PUT', '/api/account/platform-sync', [
            'external_user_id' => $externalUserId,
            'member_sync' => $sync->toArray(),
        ]);
    }

    public function mintMemberToken(string $externalUserId, ?IntegrationMemberSyncData $sync = null): array
    {
        return $this->http->memberRequest(
            'POST',
            '/api/account/member-token',
            $externalUserId,
            sync: $sync,
        );
    }
}
