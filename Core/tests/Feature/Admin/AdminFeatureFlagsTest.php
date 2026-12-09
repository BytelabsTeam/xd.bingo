<?php

namespace Tests\Feature\Admin;

use App\Enums\ProductFeature;
use App\Enums\ProductGame;
use App\Enums\ProductSettingKey;
use App\Models\ProductSetting;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Support\Facades\Cache;

class AdminFeatureFlagsTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_admin_can_read_and_update_feature_flags(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/features')
            ->assertOk()
            ->assertJsonPath('features.random_match', true);

        $payload = ProductFeature::defaults();
        $payload['random_match'] = false;
        $payload['discovery'] = false;

        $this->putJson('/api/admin/features', ['features' => $payload])
            ->assertOk()
            ->assertJsonPath('features.random_match', false)
            ->assertJsonPath('features.discovery', false);

        $this->assertDatabaseHas('product_settings', [
            'key' => ProductSettingKey::FeaturesEnabled->value,
        ]);
    }

    public function test_admin_can_read_and_update_game_flags(): void
    {
        $this->actingAsAdmin();

        $this->getJson('/api/admin/games/flags')
            ->assertOk()
            ->assertJsonPath('games.truth_or_dare', true);

        $payload = ProductGame::defaults();
        $payload['truth_or_dare'] = false;

        $this->putJson('/api/admin/games/flags', ['games' => $payload])
            ->assertOk()
            ->assertJsonPath('games.truth_or_dare', false);
    }

    public function test_admin_can_sync_beta_users(): void
    {
        $beta = User::factory()->create(['is_beta' => false]);
        $existingBeta = User::factory()->create(['is_beta' => true]);

        $this->actingAsAdmin();

        $this->putJson('/api/admin/beta-users', [
            'user_ids' => [$beta->id],
        ])->assertOk()
            ->assertJsonPath('user_ids', [$beta->id]);

        $this->assertTrue($beta->fresh()->is_beta);
        $this->assertFalse($existingBeta->fresh()->is_beta);
    }

    public function test_admin_can_list_beta_users(): void
    {
        $beta = User::factory()->create(['is_beta' => true, 'display_name' => 'Beta Member']);
        User::factory()->create(['is_beta' => false]);

        $this->actingAsAdmin();

        $this->getJson('/api/admin/beta-users')
            ->assertOk()
            ->assertJsonPath('data.0.id', $beta->id)
            ->assertJsonPath('data.0.is_beta', true);
    }
}
