<?php

namespace App\Services\Realtime;

use App\Models\User;
use App\Services\Miniapp\MiniappBootstrapService;
use App\Support\RealtimeChannel;
use Laravel\Reverb\Contracts\Connection;

/**
 * Discrete bootstrap slices (contract 5.0.0) — client may fire several in parallel;
 * each replies when ready via MemberBootstrapSliceFetched / MemberRpcFailed.
 */
class RealtimeBootstrapSliceHandler
{
    private const REQUEST_ID_MAX_LENGTH = 64;

    private const SLICES = ['profile', 'subscription', 'entitlements', 'remaining_quotas', 'likes', 'profile_views', 'realtime'];

    public function __construct(
        private readonly MiniappBootstrapService $bootstrap,
        private readonly RealtimeSocketResponder $socketResponder,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Connection $connection, User $user, string $slice, array $data): void
    {
        $requestId = $data['request_id'] ?? null;
        if (! is_string($requestId) || $requestId === '' || strlen($requestId) > self::REQUEST_ID_MAX_LENGTH) {
            $this->fail($connection, $user, is_string($requestId) ? $requestId : null, 'validation_failed', 'request_id is required.');

            return;
        }

        if (! in_array($slice, self::SLICES, true)) {
            $this->fail($connection, $user, $requestId, 'validation_failed', 'Unknown bootstrap slice.');

            return;
        }

        $payload = $this->bootstrap->sliceForUser($user, $slice);

        $this->socketResponder->send(
            $connection,
            'private-'.RealtimeChannel::user($user->id),
            'MemberBootstrapSliceFetched',
            [
                'request_id' => $requestId,
                'slice' => $slice,
                'data' => $payload,
            ],
        );
    }

    /**
     * @return list<string>
     */
    public static function slices(): array
    {
        return self::SLICES;
    }

    private function fail(
        Connection $connection,
        User $user,
        ?string $requestId,
        string $errorCode,
        string $message,
    ): void {
        $this->socketResponder->send(
            $connection,
            'private-'.RealtimeChannel::user($user->id),
            'MemberRpcFailed',
            [
                'request_id' => $requestId,
                'error_code' => $errorCode,
                'message' => $message,
                'status' => 422,
                'body' => null,
            ],
        );
    }
}
