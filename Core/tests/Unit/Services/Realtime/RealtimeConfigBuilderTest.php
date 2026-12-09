<?php

namespace Tests\Unit\Services\Realtime;

use App\Models\User;
use App\Services\Realtime\RealtimeConfigBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RealtimeConfigBuilderTest extends TestCase
{
    use RefreshDatabase;

    public function test_realtime_config_uses_client_facing_reverb_endpoint(): void
    {
        config()->set('broadcasting.connections.reverb', [
            'key' => 'test-key',
            'client' => [
                'host' => 'ws.example.com',
                'port' => 443,
                'scheme' => 'https',
            ],
        ]);

        $user = User::factory()->create();
        $config = app(RealtimeConfigBuilder::class)->forUser($user);

        $this->assertSame('ws.example.com', $config['host']);
        $this->assertSame(443, $config['port']);
        $this->assertSame('https', $config['scheme']);
        $this->assertSame('reverb', $config['broadcaster']);
        $this->assertSame('test-key', $config['key']);
    }
}
