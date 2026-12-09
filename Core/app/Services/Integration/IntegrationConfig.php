<?php

namespace App\Services\Integration;

use App\Enums\Platform;

class IntegrationConfig
{
    /** @return array<string, array{platform: Platform, secret: ?string, webhook_url: ?string}> */
    public function platforms(): array
    {
        return config('nahsenas.integrations', []);
    }

    public function resolvePlatformFromSecret(string $secret): ?Platform
    {
        foreach ($this->platforms() as $config) {
            $expected = $config['secret'] ?? null;
            if ($expected !== null && $expected !== '' && hash_equals($expected, $secret)) {
                return $config['platform'];
            }
        }

        return null;
    }

    public function webhookUrl(Platform $platform): ?string
    {
        foreach ($this->platforms() as $config) {
            if ($config['platform'] === $platform) {
                $url = $config['webhook_url'] ?? null;

                return $url !== '' ? $url : null;
            }
        }

        return null;
    }

    public function isIntegrationPlatform(Platform $platform): bool
    {
        return $platform !== Platform::Web;
    }
}
