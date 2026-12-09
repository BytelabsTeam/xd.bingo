<?php

namespace App\Services\Core\Transport;

use App\Contracts\Core\MemberRpcClientInterface;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use App\Exceptions\FeatureDisabledException;
use App\Exceptions\PlanGateException;
use App\Support\NahsenasCoreUrl;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use WebSocket\Client as WebSocketClient;
use WebSocket\ConnectionException;
use WebSocket\TimeoutException;

/**
 * Server-side Core member product calls via Reverb `client-member-rpc`
 * (contract 5.0.0 — retired member HTTP returns 410).
 *
 * Uses platform secret only to mint a Sanctum member token, then connects to
 * Core Reverb like the Mini App (no dependency on CoreHttpClient — avoids cycles).
 */
class MemberRpcClient implements MemberRpcClientInterface
{
    private const TOKEN_CACHE_TTL_SECONDS = 3600;

    private const RPC_TIMEOUT_SECONDS = 25;

    public function call(
        string $externalUserId,
        string $method,
        string $path,
        array $params = [],
    ): array {
        $rpcPath = ltrim($path, '/');
        if (str_starts_with($rpcPath, 'api/')) {
            $rpcPath = substr($rpcPath, 4);
        }

        $token = $this->memberToken($externalUserId);
        try {
            $realtime = $this->realtimeConfig($token);
        } catch (CoreApiException $e) {
            if ($e->statusCode === 401) {
                Cache::forget('bot_member_token:'.$externalUserId);
                $token = $this->memberToken($externalUserId);
                $realtime = $this->realtimeConfig($token);
            } else {
                throw $e;
            }
        }
        $userChannel = (string) ($realtime['user_channel'] ?? '');
        $channelName = str_starts_with($userChannel, 'private-')
            ? $userChannel
            : 'private-'.$userChannel;

        if ($channelName === 'private-' || ($realtime['key'] ?? '') === '') {
            throw new CoreApiException('Realtime config incomplete for member RPC.', 502);
        }

        $requestId = (string) Str::uuid();
        $wsUrl = $this->websocketUrl($realtime);

        $client = CoreWebSocketFactory::make($wsUrl, self::RPC_TIMEOUT_SECONDS);

        try {
            $socketId = $this->waitForConnectionEstablished($client);
            $auth = $this->authorizeChannel($token, (string) ($realtime['auth_endpoint'] ?? ''), $socketId, $channelName);
            $this->subscribe($client, $channelName, $auth);
            $this->waitForSubscription($client);
            $this->whisperMemberRpc($client, $channelName, $requestId, $method, $rpcPath, $params);

            return $this->waitForRpcResult($client, $requestId);
        } catch (TimeoutException $e) {
            throw new CoreApiException('Member RPC timed out: '.$e->getMessage(), 504);
        } catch (ConnectionException $e) {
            throw new CoreApiException('Member RPC connection failed: '.$e->getMessage(), 502);
        } finally {
            try {
                $client->close();
            } catch (\Throwable) {
            }
        }
    }

    private function memberToken(string $externalUserId): string
    {
        $cacheKey = 'bot_member_token:'.$externalUserId;

        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $response = $this->integrationHttp()
            ->withHeaders(['X-Acting-External-User-Id' => $externalUserId])
            ->post('/api/account/member-token');

        if (! $response->successful()) {
            throw new CoreApiException(
                (string) ($response->json('message') ?? 'Failed to mint member token.'),
                $response->status(),
                is_array($response->json()) ? $response->json() : null,
            );
        }

        $token = (string) ($response->json('token') ?? '');

        if ($token === '') {
            throw new CoreApiException('Core member token was not returned.', 502);
        }

        Cache::put($cacheKey, $token, self::TOKEN_CACHE_TTL_SECONDS);

        return $token;
    }

    /**
     * @return array<string, mixed>
     */
    private function realtimeConfig(string $memberToken): array
    {
        $response = CoreProxy::apply(
            Http::baseUrl(NahsenasCoreUrl::s2sBaseUrl())
                ->timeout((int) config('nahsenas.http_timeout', 30))
                ->acceptJson()
                ->withToken($memberToken)
                ->withHeaders(array_filter([
                    'X-Platform' => 'bale',
                    'X-Contract-Version' => config('nahsenas.contract_version')
                        ? (string) config('nahsenas.contract_version')
                        : null,
                ]))
        )->get('/api/realtime/config');

        if (! $response->successful()) {
            if ($response->status() === 401) {
                // Caller should remint; clear all bot member tokens is heavy — forget nothing here
                // and let next mint overwrite after cache TTL / explicit forget from call site.
            }

            throw new CoreApiException(
                (string) ($response->json('message') ?? 'Failed to load realtime config.'),
                $response->status(),
                is_array($response->json()) ? $response->json() : null,
            );
        }

        $body = $response->json();
        $realtime = is_array($body['realtime'] ?? null) ? $body['realtime'] : $body;

        if (! is_array($realtime)) {
            throw new CoreApiException('Invalid realtime config payload.', 502);
        }

        foreach (['host', 'port', 'scheme', 'key', 'auth_endpoint'] as $key) {
            $override = config('realtime.'.$key);
            if ($override !== null && $override !== '') {
                $realtime[$key] = $override;
            }
        }

        return $realtime;
    }

    /**
     * @param  array<string, mixed>  $realtime
     */
    private function websocketUrl(array $realtime): string
    {
        $host = (string) ($realtime['host'] ?? '');
        $port = (int) ($realtime['port'] ?? 0);
        $httpScheme = strtolower((string) ($realtime['scheme'] ?? 'https'));
        $key = rawurlencode((string) ($realtime['key'] ?? ''));

        $wsScheme = self::resolveWebSocketScheme($httpScheme, $port);

        if ($port <= 0) {
            $port = $wsScheme === 'wss' ? 443 : 80;
        }

        return sprintf(
            '%s://%s:%d/app/%s?protocol=7&client=php&version=1.0&flash=false',
            $wsScheme,
            $host,
            $port,
            $key,
        );
    }

    /**
     * Map realtime HTTP scheme + port to ws/wss.
     *
     * Core often advertises scheme=https with Reverb on :8080 (plain TCP). Using
     * wss there yields OpenSSL "wrong version number". Prefer explicit
     * NAHSENAS_REALTIME_SCHEME; otherwise treat non-TLS ports as plain ws.
     */
    public static function resolveWebSocketScheme(string $httpScheme, int $port): string
    {
        $httpScheme = strtolower($httpScheme);

        if ($httpScheme === 'http' || $httpScheme === 'ws') {
            return 'ws';
        }

        if ($httpScheme === 'https' || $httpScheme === 'wss') {
            // Common plain-Reverb ports — do not speak TLS unless on 443/8443.
            if ($port > 0 && ! in_array($port, [443, 8443], true)) {
                return 'ws';
            }

            return 'wss';
        }

        return 'wss';
    }

    private function waitForConnectionEstablished(WebSocketClient $client): string
    {
        $deadline = microtime(true) + self::RPC_TIMEOUT_SECONDS;

        while (microtime(true) < $deadline) {
            $raw = $client->receive();
            $message = $this->decode($raw);

            if (($message['event'] ?? null) === 'pusher:connection_established') {
                $data = $this->decodeData($message['data'] ?? null);
                $socketId = (string) ($data['socket_id'] ?? '');

                if ($socketId !== '') {
                    return $socketId;
                }
            }
        }

        throw new CoreApiException('Timed out waiting for Pusher connection.', 504);
    }

    /**
     * @return array<string, mixed>
     */
    private function authorizeChannel(
        string $memberToken,
        string $authEndpoint,
        string $socketId,
        string $channelName,
    ): array {
        if ($authEndpoint === '') {
            $authEndpoint = NahsenasCoreUrl::s2sBaseUrl().'/api/broadcasting/auth';
        }

        $response = CoreProxy::apply(
            Http::timeout((int) config('nahsenas.http_timeout', 30))
                ->acceptJson()
                ->asJson()
                ->withToken($memberToken)
                ->withHeaders(['X-Platform' => 'bale'])
        )->post($authEndpoint, [
            'socket_id' => $socketId,
            'channel_name' => $channelName,
        ]);

        if (! $response->successful()) {
            throw new CoreApiException(
                (string) ($response->json('message') ?? 'Channel auth failed.'),
                $response->status(),
                is_array($response->json()) ? $response->json() : null,
            );
        }

        $body = $response->json();

        return is_array($body) ? $body : [];
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function subscribe(WebSocketClient $client, string $channelName, array $auth): void
    {
        $payload = [
            'event' => 'pusher:subscribe',
            'data' => [
                'channel' => $channelName,
                'auth' => (string) ($auth['auth'] ?? ''),
            ],
        ];

        if (isset($auth['channel_data'])) {
            $payload['data']['channel_data'] = $auth['channel_data'];
        }

        $client->send(json_encode($payload, JSON_THROW_ON_ERROR));
    }

    private function waitForSubscription(WebSocketClient $client): void
    {
        $deadline = microtime(true) + self::RPC_TIMEOUT_SECONDS;

        while (microtime(true) < $deadline) {
            $message = $this->decode($client->receive());
            $event = (string) ($message['event'] ?? '');

            if ($event === 'pusher_internal:subscription_succeeded'
                || $event === 'pusher:subscription_succeeded') {
                return;
            }

            if ($event === 'pusher:error') {
                throw new CoreApiException('Pusher subscribe error: '.json_encode($message['data'] ?? []), 502);
            }
        }

        throw new CoreApiException('Timed out waiting for channel subscription.', 504);
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function whisperMemberRpc(
        WebSocketClient $client,
        string $channelName,
        string $requestId,
        string $method,
        string $path,
        array $params,
    ): void {
        $client->send(json_encode([
            'event' => 'client-member-rpc',
            'channel' => $channelName,
            'data' => json_encode([
                'request_id' => $requestId,
                'method' => strtoupper($method),
                'path' => $path,
                'params' => $params,
                'platform' => 'telegram',
            ], JSON_THROW_ON_ERROR),
        ], JSON_THROW_ON_ERROR));
    }

    /**
     * @return array<string, mixed>
     */
    private function waitForRpcResult(WebSocketClient $client, string $requestId): array
    {
        $deadline = microtime(true) + self::RPC_TIMEOUT_SECONDS;

        while (microtime(true) < $deadline) {
            $message = $this->decode($client->receive());
            $event = ltrim((string) ($message['event'] ?? ''), '.');
            $data = $this->decodeData($message['data'] ?? null);

            if (($data['request_id'] ?? null) !== $requestId) {
                continue;
            }

            if ($event === 'MemberRpcSucceeded') {
                $status = (int) ($data['status'] ?? 200);
                $body = $data['body'] ?? [];

                if ($status >= 200 && $status < 300) {
                    return is_array($body) ? $body : [];
                }

                $this->throwFromRpcFailure($status, is_array($body) ? $body : [], (string) ($data['message'] ?? 'RPC failed'));
            }

            if ($event === 'MemberRpcFailed') {
                $status = (int) ($data['status'] ?? 422);
                $body = is_array($data['body'] ?? null) ? $data['body'] : [];
                $message = (string) ($data['message'] ?? 'Member RPC failed');

                $this->throwFromRpcFailure($status, $body, $message);
            }
        }

        throw new CoreApiException('Timed out waiting for member RPC response.', 504);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function throwFromRpcFailure(int $status, array $body, string $message): never
    {
        if ($this->isPlanGateError($status, $body)) {
            throw new PlanGateException(
                errorCode: (string) ($body['code'] ?? 'plan.access_denied'),
                status: $status,
                params: is_array($body['params'] ?? null) ? $body['params'] : [],
                message: $message,
            );
        }

        if ($status === 422) {
            $code = $body['code'] ?? null;

            throw new BusinessRuleException(
                $message !== '' ? $message : 'Business rule failed.',
                is_string($code) && $code !== '' ? $code : null,
            );
        }

        if ($status === 503 && ($body['code'] ?? null) === 'feature.disabled') {
            throw new FeatureDisabledException(
                feature: (string) (($body['params']['feature'] ?? '') ?: ''),
                message: $message,
            );
        }

        throw new CoreApiException($message, $status > 0 ? $status : 502, $body);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function isPlanGateError(int $status, array $body): bool
    {
        $code = $body['code'] ?? null;

        if (! is_string($code) || $code === '') {
            return false;
        }

        if ($status === 403 && $code === 'plan.access_denied') {
            return true;
        }

        if ($status === 429 && $code === 'plan.quota_exceeded') {
            return true;
        }

        return false;
    }

    private function integrationHttp(): \Illuminate\Http\Client\PendingRequest
    {
        $headers = ['Accept' => 'application/json'];
        $secret = config('nahsenas.integration_secret');

        if ($secret) {
            $headers['Authorization'] = 'Bearer '.$secret;
        }

        $contractVersion = config('nahsenas.contract_version');
        if ($contractVersion) {
            $headers['X-Contract-Version'] = (string) $contractVersion;
        }

        return CoreProxy::apply(
            Http::baseUrl(NahsenasCoreUrl::s2sBaseUrl())
                ->timeout((int) config('nahsenas.http_timeout', 30))
                ->acceptJson()
                ->asJson()
                ->withHeaders($headers)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(mixed $raw): array
    {
        if (! is_string($raw) || $raw === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            Log::warning('member_rpc_ws_non_json', ['raw' => mb_substr($raw, 0, 200)]);

            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeData(mixed $data): array
    {
        if (is_array($data)) {
            return $data;
        }

        if (! is_string($data) || $data === '') {
            return [];
        }

        try {
            $decoded = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }
}
