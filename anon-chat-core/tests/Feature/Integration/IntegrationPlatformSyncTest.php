<?php

namespace Tests\Feature\Integration;

use App\Enums\Platform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationPlatformSyncTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_platform_sync_endpoint_registers_user(): void
    {
        $response = $this->putJson('/api/account/platform-sync', [
            'external_user_id' => 'bale-sync-endpoint',
            'member_sync' => [
                'metadata' => ['locale' => 'fa'],
            ],
        ], [
            'Authorization' => 'Bearer '.self::BALE_SECRET,
        ]);

        $response->assertOk()
            ->assertJsonStructure(['id', 'referral_code', 'active_platform']);

        $this->assertDatabaseHas('user_platforms', [
            'platform' => Platform::Bale->value,
            'external_user_id' => 'bale-sync-endpoint',
        ]);
    }
}
