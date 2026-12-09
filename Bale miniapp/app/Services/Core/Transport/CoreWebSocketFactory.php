<?php

namespace App\Services\Core\Transport;

use WebSocket\Client as WebSocketClient;

/**
 * Build a WebSocket client for Core Reverb, honoring NAHSENAS_CORE_*_PROXY.
 */
final class CoreWebSocketFactory
{
    public static function make(string $wsUrl, int $timeout): WebSocketClient
    {
        $options = ['timeout' => $timeout];
        $proxy = CoreProxy::url();

        if ($proxy === null) {
            return new WebSocketClient($wsUrl, $options);
        }

        return new ProxiedWebSocketClient($wsUrl, $options, $proxy);
    }
}
