<?php

namespace Tests\Feature\Integration;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class IntegrationContractTest extends TestCase
{
    use RefreshDatabase;

    public function test_contract_endpoint_returns_version_metadata(): void
    {
        $version = (string) config('nahsenas.integration_contract.version');

        $this->getJson('/api/integration/contract')
            ->assertOk()
            ->assertJsonPath('version', $version)
            ->assertJsonPath('min_supported', '1.0.0')
            ->assertJsonPath('realtime_payload_version', 2)
            ->assertJsonStructure([
                'version',
                'min_supported',
                'realtime_payload_version',
                'release_notes_url',
                'required_actions' => [
                    'direct_core_mini_app',
                    'mini_app_ws_chat_ui',
                    'webhook_only_bots',
                    'chat_media_urls',
                    'referral_deep_links',
                    'plan_purchase',
                    'onboarding_photo_analysis',
                    'onboarding_tag_restart',
                    'profile_photo_management',
                    'support_chat',
                ],
            ]);
    }

    public function test_realtime_config_includes_contract_version(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/realtime/config')
            ->assertOk()
            ->assertJsonPath('contract_version', (string) config('nahsenas.integration_contract.version'))
            ->assertJsonPath('realtime_payload_version', 2);
    }
}
