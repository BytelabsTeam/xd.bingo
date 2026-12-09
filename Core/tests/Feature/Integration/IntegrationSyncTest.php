<?php

namespace Tests\Feature\Integration;

use App\Enums\Platform;
use App\Models\User;
use App\Models\UserPlatform;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationSyncTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_sync_updates_platform_row_without_overwriting_user_display_name(): void
    {
        $user = User::factory()->create(['display_name' => 'Canonical Name']);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-sync-1',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $this->withHeaders($this->baleHeaders('bale-sync-1'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => ['display_name' => 'Bale Only Name'],
            ]))
            ->assertOk();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'display_name' => 'Canonical Name',
        ]);

        $this->assertDatabaseHas('user_platforms', [
            'external_user_id' => 'bale-sync-1',
            'platform_display_name' => 'Bale Only Name',
        ]);
    }
}
