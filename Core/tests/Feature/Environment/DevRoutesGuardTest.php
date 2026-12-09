<?php

namespace Tests\Feature\Environment;

use App\Enums\Platform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevRoutesGuardTest extends TestCase
{
    use RefreshDatabase;

    public function test_dev_seed_logins_returns_404_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->getJson('/api/dev/seed-logins')->assertNotFound();
    }

    public function test_account_login_returns_404_in_production(): void
    {
        $this->app['env'] = 'production';

        $this->postJson('/api/account/login', [
            'platform' => Platform::Web->value,
            'external_user_id' => 'seed-web-1',
            'display_name' => 'Test User',
        ])->assertNotFound();
    }

    public function test_dev_seed_logins_works_in_local(): void
    {
        $this->app['env'] = 'local';

        $this->getJson('/api/dev/seed-logins')->assertOk();
    }

    public function test_account_login_works_in_testing(): void
    {
        $response = $this->postJson('/api/account/login', [
            'platform' => Platform::Web->value,
            'external_user_id' => 'seed-web-guard-1',
            'display_name' => 'Guard Test',
        ]);

        $response->assertOk()
            ->assertJsonStructure(['token', 'member' => ['id']]);
    }
}
