<?php

namespace App\Services\MiniApp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Maps Core Sanctum member tokens (minted via POST /account/member-token) to the
 * Telegram external_user_id so Telegram-only platform routes can authorize the
 * same Bearer the Mini App uses for direct Core REST.
 *
 * Mapping is stored forever to match Core member-token non-expiry. Call
 * {@see revoke()} when a token must stop authorizing platform routes.
 */
class MiniAppTokenService
{
    private const CACHE_PREFIX = 'miniapp:core_token:';

    public function remember(string $coreToken, string $externalUserId): void
    {
        Cache::forever(
            self::CACHE_PREFIX.$this->hash($coreToken),
            $externalUserId,
        );
    }

    /**
     * Issue a stand-in token for feature tests of Telegram-only routes.
     * Production auth uses {@see remember()} with a real Core Sanctum token.
     */
    public function issue(string $externalUserId): string
    {
        $token = 'platform-'.Str::random(48);
        $this->remember($token, $externalUserId);

        return $token;
    }

    public function resolve(string $coreToken): ?string
    {
        $externalUserId = Cache::get(self::CACHE_PREFIX.$this->hash($coreToken));

        return is_string($externalUserId) && $externalUserId !== '' ? $externalUserId : null;
    }

    public function revoke(string $coreToken): void
    {
        Cache::forget(self::CACHE_PREFIX.$this->hash($coreToken));
    }

    private function hash(string $coreToken): string
    {
        return hash('sha256', $coreToken);
    }
}
