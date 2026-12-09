<?php

namespace Tests\Concerns;

trait IntegrationTestHelpers
{
    protected const BALE_SECRET = 'test-bale-secret';

    protected const TELEGRAM_SECRET = 'test-telegram-secret';

    protected const RUBIKA_SECRET = 'test-rubika-secret';

    protected const BALE_WEBHOOK_URL = 'https://bale-integration.test/webhook';

    protected const TELEGRAM_WEBHOOK_URL = 'https://telegram-integration.test/webhook';

    protected const RUBIKA_WEBHOOK_URL = 'https://rubika-integration.test/webhook';

    /** @return array<string, string> */
    protected function baleHeaders(string $externalUserId): array
    {
        return $this->integrationHeaders(self::BALE_SECRET, $externalUserId);
    }

    /** @return array<string, string> */
    protected function telegramHeaders(string $externalUserId): array
    {
        return $this->integrationHeaders(self::TELEGRAM_SECRET, $externalUserId);
    }

    /** @return array<string, string> */
    protected function rubikaHeaders(string $externalUserId): array
    {
        return $this->integrationHeaders(self::RUBIKA_SECRET, $externalUserId);
    }

    /** @return array<string, mixed> */
    protected function memberSyncBody(array $sync): array
    {
        return ['member_sync' => $sync];
    }

    /** @return array<string, string> */
    protected function integrationHeaders(string $secret, string $externalUserId, ?string $actingUserId = null): array
    {
        $headers = [
            'Authorization' => 'Bearer '.$secret,
            'X-Acting-External-User-Id' => $externalUserId,
            'Accept' => 'application/json',
        ];

        if ($actingUserId !== null) {
            $headers['X-Acting-User-Id'] = $actingUserId;
        }

        return $headers;
    }

    /** @deprecated Use baleHeaders() or telegramHeaders() */
    protected function integrationJson(string $secret, string $externalUserId): array
    {
        return [
            'Authorization' => 'Bearer '.$secret,
            'X-Acting-External-User-Id' => $externalUserId,
        ];
    }
}
