<?php

namespace Tests\Unit;

use App\Support\NahsenasCoreUrl;
use Tests\TestCase;

class NahsenasCoreUrlTest extends TestCase
{
    public function test_s2s_falls_back_from_docker_bridge_to_public_browser_url(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://172.17.0.1:8093',
            'nahsenas.browser_core_base_url' => 'https://chat.blubank.shop',
        ]);

        $this->assertSame('https://chat.blubank.shop', NahsenasCoreUrl::s2sBaseUrl());
    }

    public function test_s2s_keeps_matching_local_urls(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://localhost:8093',
            'nahsenas.browser_core_base_url' => 'http://localhost:8093',
        ]);

        $this->assertSame('http://localhost:8093', NahsenasCoreUrl::s2sBaseUrl());
    }

    public function test_s2s_keeps_public_configured_url(): void
    {
        config([
            'nahsenas.core_base_url' => 'https://chat.blubank.shop',
            'nahsenas.browser_core_base_url' => 'https://chat.blubank.shop',
        ]);

        $this->assertSame('https://chat.blubank.shop', NahsenasCoreUrl::s2sBaseUrl());
    }

    public function test_realtime_coerces_public_8080_to_443_in_production(): void
    {
        config([
            'app.env' => 'production',
            'nahsenas.browser_core_base_url' => 'https://chat.blubank.shop',
            'realtime.host' => 'chat.blubank.shop',
            'realtime.port' => '8080',
            'realtime.scheme' => 'https',
            'realtime.auth_endpoint' => 'https://chat.blubank.shop/api/broadcasting/auth',
        ]);

        $realtime = NahsenasCoreUrl::browserRealtime();

        $this->assertSame('443', $realtime['port']);
        $this->assertSame('https', $realtime['scheme']);
        $this->assertSame('chat.blubank.shop', $realtime['host']);
    }

    public function test_detects_private_hosts(): void
    {
        $this->assertTrue(NahsenasCoreUrl::isPrivateOrLocalHost('http://172.17.0.1:8093'));
        $this->assertTrue(NahsenasCoreUrl::isPrivateOrLocalHost('http://127.0.0.1:8093'));
        $this->assertTrue(NahsenasCoreUrl::isPrivateOrLocalHost('http://localhost:8093'));
        $this->assertFalse(NahsenasCoreUrl::isPrivateOrLocalHost('https://chat.blubank.shop'));
    }
}
