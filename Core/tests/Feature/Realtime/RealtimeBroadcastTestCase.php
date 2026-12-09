<?php

namespace Tests\Feature\Realtime;

use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

abstract class RealtimeBroadcastTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
    }

    protected function flushDeferredCallbacks(): void
    {
        defer()->invoke();
    }
}
