<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class LoggingConfigTest extends TestCase
{
    #[Test]
    public function production_docker_log_channel_is_defined(): void
    {
        $channels = config('logging.channels');

        $this->assertArrayHasKey('docker', $channels);
        $this->assertSame('stack', $channels['docker']['driver']);
        $this->assertSame(['json'], $channels['docker']['channels']);

        $this->assertArrayHasKey('json', $channels);
        $this->assertSame('monolog', $channels['json']['driver']);
    }

    #[Test]
    public function default_log_channel_from_production_env_resolves(): void
    {
        config(['logging.default' => 'docker']);

        $channel = config('logging.channels.docker');

        $this->assertSame('stack', $channel['driver']);
        $this->assertContains('json', $channel['channels']);
    }
}
