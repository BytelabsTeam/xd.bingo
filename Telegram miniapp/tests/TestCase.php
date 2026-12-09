<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function createApplication(): Application
    {
        $app = require __DIR__.'/../bootstrap/app.php';

        $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('queue.default', 'sync');
        $app['config']->set('nahsenas.core_base_url', 'https://core.test');
        $app['config']->set('nahsenas.integration_secret', 'test-telegram-secret');
        $app['config']->set('telegram.bot_token', '123456:TEST');
        $app['config']->set('telegram.webhook_secret', 'test-webhook-secret');
        $app['config']->set('telegram.api_base_url', 'https://api.telegram.test');
        $app['config']->set('telegram.mock_profile_photo', false);

        return $app;
    }
}
