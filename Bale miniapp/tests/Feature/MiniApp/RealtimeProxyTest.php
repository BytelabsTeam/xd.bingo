<?php

namespace Tests\Feature\MiniApp;

use App\Services\MiniApp\MiniAppTokenService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class RealtimeProxyTest extends TestCase
{
    public function test_realtime_config_proxies_to_core_and_rewrites_auth_endpoint(): void
    {
        config([
            'nahsenas.core_base_url' => 'https://core.test',
            'nahsenas.browser_core_base_url' => 'https://core.test',
            'nahsenas.contract_version' => '8.0.0',
            'app.url' => 'https://xd.bingo',
        ]);

        Http::fake([
            'https://core.test/api/realtime/config' => Http::response([
                'key' => 'nahsenas-prod-key',
                'host' => 'chat.blubank.shop',
                'port' => 443,
                'scheme' => 'https',
                'auth_endpoint' => 'https://chat.blubank.shop/api/broadcasting/auth',
                'user_channel' => 'private-user.42',
            ], 200),
        ]);

        $token = app(MiniAppTokenService::class)->issue('999');

        $response = $this->withToken($token)->getJson('/api/miniapp/realtime/config');

        $response->assertOk()
            ->assertJsonPath('host', 'chat.blubank.shop');

        $authEndpoint = (string) $response->json('auth_endpoint');
        $this->assertStringEndsWith('/api/miniapp/broadcasting/auth', $authEndpoint);
        $this->assertStringNotContainsString('chat.blubank.shop', $authEndpoint);

        Http::assertSent(function ($request) use ($token) {
            return $request->url() === 'https://core.test/api/realtime/config'
                && $request->hasHeader('Authorization', 'Bearer '.$token)
                && $request->hasHeader('X-Platform', 'bale');
        });
    }

    public function test_broadcasting_auth_proxies_post_to_core(): void
    {
        config([
            'nahsenas.core_base_url' => 'https://core.test',
            'nahsenas.browser_core_base_url' => 'https://core.test',
        ]);

        Http::fake([
            'https://core.test/api/broadcasting/auth' => Http::response([
                'auth' => 'reverb-key:signature',
            ], 200),
        ]);

        $token = app(MiniAppTokenService::class)->issue('999');

        $response = $this->withToken($token)->postJson('/api/miniapp/broadcasting/auth', [
            'socket_id' => '123.456',
            'channel_name' => 'private-user.42',
        ]);

        $response->assertOk()->assertJsonPath('auth', 'reverb-key:signature');

        Http::assertSent(function ($request) use ($token) {
            return $request->url() === 'https://core.test/api/broadcasting/auth'
                && $request->method() === 'POST'
                && $request->hasHeader('Authorization', 'Bearer '.$token);
        });
    }

    public function test_realtime_config_maps_core_500_to_502(): void
    {
        config([
            'nahsenas.core_base_url' => 'https://core.test',
            'nahsenas.browser_core_base_url' => 'https://core.test',
        ]);

        Http::fake([
            'https://core.test/api/realtime/config' => Http::response([
                'message' => 'Server Error',
            ], 500),
        ]);

        $token = app(MiniAppTokenService::class)->issue('999');

        $this->withToken($token)
            ->getJson('/api/miniapp/realtime/config')
            ->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Server Error');
    }

    public function test_realtime_config_rejects_placeholder_reverb_key(): void
    {
        config([
            'nahsenas.core_base_url' => 'https://core.test',
            'nahsenas.browser_core_base_url' => 'https://core.test',
        ]);

        Http::fake([
            'https://core.test/api/realtime/config' => Http::response([
                'key' => 'your-random-key-here',
                'host' => 'chat.blubank.shop',
                'port' => 443,
                'scheme' => 'https',
                'user_channel' => 'private-user.42',
            ], 200),
        ]);

        $token = app(MiniAppTokenService::class)->issue('999');

        $this->withToken($token)
            ->getJson('/api/miniapp/realtime/config')
            ->assertStatus(502)
            ->assertJsonFragment(['success' => false]);
    }

    public function test_realtime_config_requires_auth(): void
    {
        $this->getJson('/api/miniapp/realtime/config')->assertUnauthorized();
    }
}
