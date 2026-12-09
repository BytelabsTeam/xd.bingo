<?php

namespace Tests\Concerns;

trait CoreClientTestHelpers
{
    protected const CORE_SECRET = 'test-telegram-secret';

    protected const CORE_BASE_URL = 'https://core.test';

    /** @return array<string, string> */
    protected function coreHeaders(string $externalUserId): array
    {
        return [
            'Authorization' => 'Bearer '.self::CORE_SECRET,
            'X-Acting-External-User-Id' => $externalUserId,
            'Accept' => 'application/json',
        ];
    }
}
