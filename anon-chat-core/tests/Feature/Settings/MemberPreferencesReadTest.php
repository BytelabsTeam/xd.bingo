<?php

namespace Tests\Feature\Settings;

use App\Enums\AccountStatus;
use App\Enums\OnlineStatusVisibility;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberPreferencesReadTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_settings_get_tolerates_string_member_preferences(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update(['member_preferences' => json_encode('corrupt')]);

        $user->refresh();
        Sanctum::actingAs($user);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('preferences.online_status_visibility', OnlineStatusVisibility::Everybody->value)
            ->assertJsonPath('preferences.delivery_mode', 'ActivePlatformOnly');
    }

    public function test_settings_get_decodes_double_encoded_member_preferences(): void
    {
        $user = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
        ]);

        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'member_preferences' => json_encode(json_encode([
                    'online_status_visibility' => OnlineStatusVisibility::Nobody->value,
                ])),
            ]);

        $user->refresh();
        Sanctum::actingAs($user);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('preferences.online_status_visibility', OnlineStatusVisibility::Nobody->value);
    }
}
