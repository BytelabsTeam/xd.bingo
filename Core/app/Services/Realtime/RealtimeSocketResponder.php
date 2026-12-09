<?php

namespace App\Services\Realtime;

use Illuminate\Support\Facades\Log;
use Laravel\Reverb\Contracts\Connection;
use Throwable;

/**
 * Push a Pusher-protocol event directly onto the requesting Reverb connection.
 *
 * Used for request/response fetch (inbox/messages) so replies skip the
 * Laravel broadcast queue and HTTP round-trip back into Reverb — required for
 * WS fetch to beat REST latency.
 */
class RealtimeSocketResponder
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public function send(Connection $connection, string $channel, string $event, array $payload): bool
    {
        try {
            $connection->send(json_encode([
                'event' => $event,
                'channel' => $channel,
                'data' => json_encode($payload, JSON_THROW_ON_ERROR),
            ], JSON_THROW_ON_ERROR));

            return true;
        } catch (Throwable $e) {
            Log::warning('realtime.socket_responder.send_failed', [
                'connection_id' => $connection->id(),
                'channel' => $channel,
                'event' => $event,
                'message' => $e->getMessage(),
            ]);

            return false;
        }
    }
}
