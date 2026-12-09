<?php

namespace App\Services\Realtime;

use Illuminate\Support\Facades\Cache;

/**
 * Replay guard for `client-member-rpc`.
 *
 * A WS frame can reach the server more than once (reconnect replay, proxy
 * retransmit). Without a guard the dispatcher re-invokes the controller and
 * mutating actions such as Discovery.ReportUser insert a second row.
 * Claims are keyed by user + `request_id`, which the client regenerates for
 * every genuine attempt.
 */
class RealtimeMemberRpcIdempotency
{
    private const TTL_SECONDS = 300;

    private const PENDING = 'pending';

    /** GET/HEAD are idempotent by definition — only guard mutating verbs. */
    public function guardsMethod(string $method): bool
    {
        return in_array(strtoupper($method), ['POST', 'PUT', 'PATCH', 'DELETE'], true);
    }

    /**
     * Reserve the request for this frame. Returns false when the same
     * `request_id` was already claimed — that frame is a replay.
     */
    public function claim(int $userId, string $requestId): bool
    {
        return Cache::add($this->key($userId, $requestId), self::PENDING, self::TTL_SECONDS);
    }

    /**
     * Response frame recorded for a completed request, or null while the
     * original invocation is still running.
     *
     * @return array{event: string, payload: array<string, mixed>}|null
     */
    public function storedResponse(int $userId, string $requestId): ?array
    {
        $stored = Cache::get($this->key($userId, $requestId));

        if (! is_array($stored) || ! is_string($stored['event'] ?? null) || ! is_array($stored['payload'] ?? null)) {
            return null;
        }

        return ['event' => $stored['event'], 'payload' => $stored['payload']];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function remember(int $userId, string $requestId, string $event, array $payload): void
    {
        Cache::put(
            $this->key($userId, $requestId),
            ['event' => $event, 'payload' => $payload],
            self::TTL_SECONDS,
        );
    }

    /** Drop the claim so the client may retry with the same `request_id`. */
    public function release(int $userId, string $requestId): void
    {
        Cache::forget($this->key($userId, $requestId));
    }

    private function key(int $userId, string $requestId): string
    {
        return 'reverb:member-rpc:'.$userId.':'.$requestId;
    }
}
