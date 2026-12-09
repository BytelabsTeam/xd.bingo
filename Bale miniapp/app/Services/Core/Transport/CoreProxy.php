<?php

namespace App\Services\Core\Transport;

use Illuminate\Http\Client\PendingRequest;

/**
 * Outbound proxy for server → Core (HTTP + WebSocket / member RPC).
 *
 * Env (see config/nahsenas.php):
 * - NAHSENAS_CORE_SOCKS_PROXY — socks5h://host:port (or host:port)
 * - NAHSENAS_CORE_HTTP_PROXY  — http://host:port (or host:port)
 *
 * SOCKS wins when both are set. Empty = direct connection.
 * HTTP uses Guzzle `proxy`; WebSocket tunnels via CoreProxyTunnel (CONNECT / SOCKS5).
 */
final class CoreProxy
{
    public static function apply(PendingRequest $request): PendingRequest
    {
        $proxy = self::url();

        if ($proxy === null) {
            return $request;
        }

        return $request->withOptions(['proxy' => $proxy]);
    }

    public static function url(): ?string
    {
        $socks = trim((string) config('nahsenas.core_socks_proxy', ''));
        if ($socks !== '') {
            return self::normalize($socks, 'socks5h');
        }

        $http = trim((string) config('nahsenas.core_http_proxy', ''));
        if ($http !== '') {
            return self::normalize($http, 'http');
        }

        return null;
    }

    private static function normalize(string $value, string $defaultScheme): string
    {
        if (! str_contains($value, '://')) {
            return $defaultScheme.'://'.$value;
        }

        return $value;
    }
}
