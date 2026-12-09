<?php

namespace App\Http\Controllers\Api\MiniApp;

use App\Http\Controllers\Api\ApiController;
use App\Services\Core\Transport\CoreProxy;
use App\Support\NahsenasCoreUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Same-origin proxies for browser → Core realtime HTTP allowlist.
 *
 * Mini App on Iranian cPanel (xd.bingo) often cannot reliably open
 * https://core…/api/realtime/config from the Bale WebView (ERR_NETWORK_CHANGED /
 * hang after TLS), while PHP on the same host can still reach Core. WebSocket
 * still goes to Core Reverb; only these HTTP hops are relayed.
 */
class RealtimeProxyController extends ApiController
{
    public function config(Request $request): JsonResponse
    {
        $token = $request->bearerToken();
        if (! is_string($token) || $token === '') {
            return $this->error('لطفاً دوباره وارد شوید.', 401);
        }

        try {
            $response = CoreProxy::apply(
                Http::baseUrl(NahsenasCoreUrl::s2sBaseUrl())
                    ->timeout((int) config('nahsenas.http_timeout', 30))
                    ->acceptJson()
                    ->withToken($token)
                    ->withHeaders([
                        'X-Platform' => 'bale',
                        'X-Contract-Version' => (string) config('nahsenas.contract_version', '8.0.0'),
                    ])
            )->get('/api/realtime/config');
        } catch (ConnectionException $e) {
            Log::warning('miniapp.realtime.config connection failed', [
                'core' => NahsenasCoreUrl::s2sBaseUrl(),
                'error' => $e->getMessage(),
            ]);

            return $this->error('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.', 502, debug: $e->getMessage());
        } catch (Throwable $e) {
            Log::error('miniapp.realtime.config proxy crashed', [
                'core' => NahsenasCoreUrl::s2sBaseUrl(),
                'error' => $e->getMessage(),
            ]);

            return $this->error('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.', 502, debug: $e->getMessage());
        }

        if (! $response->successful()) {
            return $this->coreFailure('realtime/config', $response);
        }

        $payload = $response->json();
        if (! is_array($payload)) {
            $payload = [];
        }

        $appKey = (string) (
            (isset($payload['realtime']) && is_array($payload['realtime']))
                ? ($payload['realtime']['key'] ?? '')
                : ($payload['key'] ?? '')
        );
        if ($appKey === '' || $this->isPlaceholderReverbKey($appKey)) {
            return $this->error(
                'کلید realtime کور هنوز مقدار پیش‌فرض است (your-random-key-here). در .env کور REVERB_APP_KEY / REVERB_APP_SECRET واقعی بگذار و Reverb را ری‌استارت کن.',
                502,
                debug: ['reverb_key' => $appKey !== '' ? $appKey : '(empty)'],
            );
        }

        // Echo authorizer must stay same-origin — do not send the browser back to Core HTTP.
        $platformAuth = url('/api/miniapp/broadcasting/auth');
        if (isset($payload['realtime']) && is_array($payload['realtime'])) {
            $payload['realtime']['auth_endpoint'] = $platformAuth;
        } else {
            $payload['auth_endpoint'] = $platformAuth;
        }

        return response()->json($payload, 200);
    }

    public function broadcastingAuth(Request $request): JsonResponse
    {
        $token = $request->bearerToken();
        if (! is_string($token) || $token === '') {
            return $this->error('لطفاً دوباره وارد شوید.', 401);
        }

        $socketId = (string) $request->input('socket_id', '');
        $channelName = (string) $request->input('channel_name', '');

        if ($socketId === '' || $channelName === '') {
            return $this->error('socket_id و channel_name الزامی است.', 422);
        }

        $authUrl = NahsenasCoreUrl::s2sBaseUrl().'/api/broadcasting/auth';

        try {
            $response = CoreProxy::apply(
                Http::timeout((int) config('nahsenas.http_timeout', 30))
                    ->acceptJson()
                    ->asJson()
                    ->withToken($token)
                    ->withHeaders([
                        'X-Platform' => 'bale',
                    ])
            )->post($authUrl, [
                'socket_id' => $socketId,
                'channel_name' => $channelName,
            ]);
        } catch (ConnectionException $e) {
            Log::warning('miniapp.broadcasting.auth connection failed', [
                'core' => NahsenasCoreUrl::s2sBaseUrl(),
                'error' => $e->getMessage(),
            ]);

            return $this->error('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.', 502, debug: $e->getMessage());
        } catch (Throwable $e) {
            Log::error('miniapp.broadcasting.auth proxy crashed', [
                'core' => NahsenasCoreUrl::s2sBaseUrl(),
                'error' => $e->getMessage(),
            ]);

            return $this->error('سرویس موقتاً در دسترس نیست. لطفاً دوباره تلاش کنید.', 502, debug: $e->getMessage());
        }

        if (! $response->successful()) {
            return $this->coreFailure('broadcasting/auth', $response);
        }

        $payload = $response->json();

        return response()->json(is_array($payload) ? $payload : [], 200);
    }

    private function coreFailure(string $action, Response $response): JsonResponse
    {
        $payload = $response->json();
        $coreMessage = is_array($payload) ? (string) ($payload['message'] ?? '') : '';
        $status = $response->status();

        Log::warning('miniapp.realtime.core_failure', [
            'action' => $action,
            'core' => NahsenasCoreUrl::s2sBaseUrl(),
            'status' => $status,
            'body' => is_string($response->body()) ? substr($response->body(), 0, 500) : null,
        ]);

        if ($status === 401 || $status === 403) {
            return $this->error(
                $coreMessage !== '' ? $coreMessage : 'لطفاً دوباره وارد شوید.',
                $status,
                debug: ['core_status' => $status, 'action' => $action],
            );
        }

        if ($status === 422) {
            return $this->error(
                $coreMessage !== '' ? $coreMessage : 'درخواست نامعتبر است.',
                422,
                debug: ['core_status' => $status, 'action' => $action],
            );
        }

        return $this->error(
            $coreMessage !== ''
                ? $coreMessage
                : 'سرویس realtime کور خطا داد. لطفاً دوباره تلاش کنید.',
            502,
            debug: [
                'core_status' => $status,
                'action' => $action,
                'core' => NahsenasCoreUrl::s2sBaseUrl(),
            ],
        );
    }

    private function isPlaceholderReverbKey(string $key): bool
    {
        $normalized = strtolower(trim($key));

        return in_array($normalized, [
            'your-random-key-here',
            'your-app-key',
            'changeme',
            'null',
            'undefined',
        ], true);
    }
}
