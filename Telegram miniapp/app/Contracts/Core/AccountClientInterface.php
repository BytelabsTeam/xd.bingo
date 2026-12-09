<?php

namespace App\Contracts\Core;

use App\DTO\Integration\IntegrationMemberSyncData;

interface AccountClientInterface
{
    public function me(string $externalUserId, ?IntegrationMemberSyncData $sync = null): array;

    public function setActivePlatform(string $externalUserId): array;

    public function platformSync(string $externalUserId, IntegrationMemberSyncData $sync): array;

    /**
     * Mint a full Sanctum member token for Mini App direct Core REST (contract 2.14.0).
     *
     * @return array{token: string, member?: array<string, mixed>}
     */
    public function mintMemberToken(string $externalUserId, ?IntegrationMemberSyncData $sync = null): array;
}
