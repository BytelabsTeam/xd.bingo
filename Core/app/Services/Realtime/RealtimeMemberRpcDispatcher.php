<?php

namespace App\Services\Realtime;

use App\Models\User;
use App\Support\MemberRpcPathPolicy;
use App\Support\RealtimeChannel;
use Illuminate\Support\Facades\Log;
use Laravel\Reverb\Contracts\Connection;
use Throwable;

class RealtimeMemberRpcDispatcher
{
    private const REQUEST_ID_MAX_LENGTH = 64;

    public function __construct(
        private readonly RealtimeMemberHttpInvoker $invoker,
        private readonly RealtimeSocketResponder $socketResponder,
        private readonly RealtimeMemberRpcIdempotency $idempotency,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function dispatch(Connection $connection, User $user, array $data): void
    {
        $requestId = $this->requireRequestId($data);
        if ($requestId === null) {
            $this->fail($connection, $user, $data['request_id'] ?? null, 'validation_failed', 'request_id is required.');

            return;
        }

        $method = $data['method'] ?? null;
        $path = $data['path'] ?? null;

        if (! is_string($method) || $method === '') {
            $this->fail($connection, $user, $requestId, 'validation_failed', 'method is required.');

            return;
        }

        if (! is_string($path) || $path === '') {
            $this->fail($connection, $user, $requestId, 'validation_failed', 'path is required.');

            return;
        }

        if (! MemberRpcPathPolicy::isInvokable($path, $method)) {
            $this->fail(
                $connection,
                $user,
                $requestId,
                'rpc.http_only',
                'This path is not available over WebSocket RPC.',
            );

            return;
        }

        $params = $data['params'] ?? [];
        if (! is_array($params)) {
            $this->fail($connection, $user, $requestId, 'validation_failed', 'params must be an object.');

            return;
        }

        $platform = $data['platform'] ?? null;
        if ($platform !== null && ! is_string($platform)) {
            $this->fail($connection, $user, $requestId, 'validation_failed', 'platform must be a string.');

            return;
        }

        $channel = 'private-'.RealtimeChannel::user($user->id);
        $guarded = $this->idempotency->guardsMethod($method);

        if ($guarded && ! $this->idempotency->claim($user->id, $requestId)) {
            $replay = $this->idempotency->storedResponse($user->id, $requestId);

            if ($replay !== null) {
                $this->socketResponder->send($connection, $channel, $replay['event'], $replay['payload']);

                return;
            }

            // The original invocation is still running and will send the real
            // response — answering here would settle the client's pending request early.
            Log::info('realtime.member_rpc.duplicate_request', [
                'user_id' => $user->id,
                'method' => $method,
                'path' => $path,
                'request_id' => $requestId,
            ]);

            return;
        }

        try {
            $response = $this->invoker->invoke($user, $method, $path, $params, $platform);
        } catch (Throwable $e) {
            if ($guarded) {
                $this->idempotency->release($user->id, $requestId);
            }

            Log::warning('realtime.member_rpc.invoke_failed', [
                'user_id' => $user->id,
                'method' => $method,
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
            $this->fail($connection, $user, $requestId, 'rpc.internal_error', 'Request failed.');

            return;
        }

        $status = $response->getStatusCode();
        $raw = $response->getContent();
        $decoded = null;
        if (is_string($raw) && $raw !== '') {
            try {
                $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
            } catch (Throwable) {
                $decoded = ['message' => $raw];
            }
        }

        if ($status >= 200 && $status < 300) {
            $payload = [
                'request_id' => $requestId,
                'method' => strtoupper($method),
                'path' => MemberRpcPathPolicy::normalizePath($path),
                'status' => $status,
                'body' => $decoded,
            ];

            if ($guarded) {
                $this->idempotency->remember($user->id, $requestId, 'MemberRpcSucceeded', $payload);
            }

            $this->socketResponder->send($connection, $channel, 'MemberRpcSucceeded', $payload);

            return;
        }

        $message = is_array($decoded) && isset($decoded['message']) && is_string($decoded['message'])
            ? $decoded['message']
            : 'Request failed.';
        $code = is_array($decoded) && isset($decoded['code']) && is_string($decoded['code'])
            ? $decoded['code']
            : 'rpc.http_error';

        $payload = [
            'request_id' => $requestId,
            'method' => strtoupper($method),
            'path' => MemberRpcPathPolicy::normalizePath($path),
            'status' => $status,
            'error_code' => $code,
            'message' => $message,
            'body' => $decoded,
        ];

        if ($guarded) {
            $this->idempotency->remember($user->id, $requestId, 'MemberRpcFailed', $payload);
        }

        $this->socketResponder->send($connection, $channel, 'MemberRpcFailed', $payload);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function requireRequestId(array $data): ?string
    {
        $requestId = $data['request_id'] ?? null;
        if (! is_string($requestId) || $requestId === '' || strlen($requestId) > self::REQUEST_ID_MAX_LENGTH) {
            return null;
        }

        return $requestId;
    }

    private function fail(
        Connection $connection,
        User $user,
        mixed $requestId,
        string $errorCode,
        string $message,
    ): void {
        $this->socketResponder->send(
            $connection,
            'private-'.RealtimeChannel::user($user->id),
            'MemberRpcFailed',
            [
                'request_id' => is_string($requestId) ? $requestId : null,
                'error_code' => $errorCode,
                'message' => $message,
                'status' => 422,
                'body' => null,
            ],
        );
    }
}
