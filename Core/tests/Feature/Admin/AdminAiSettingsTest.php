<?php

namespace Tests\Feature\Admin;

use App\Enums\ProductSettingKey;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;

class AdminAiSettingsTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_admin_can_set_openai_settings_and_token_is_masked(): void
    {
        $this->actingAsAdmin();

        $this->putJson('/api/admin/settings', [
            'ai' => [
                'openai_base_url' => 'https://api.openai.com/v1',
                'openai_api_token' => 'sk-test-secret',
                'openai_model' => 'gpt-4o-mini',
                'openai_vision_model' => 'gpt-4o',
            ],
        ])->assertOk();

        $this->getJson('/api/admin/settings')
            ->assertOk()
            ->assertJsonPath('ai.openai_base_url', 'https://api.openai.com/v1')
            ->assertJsonPath('ai.openai_api_token', '********')
            ->assertJsonPath('ai.openai_api_token_configured', true)
            ->assertJsonPath('ai.openai_model', 'gpt-4o-mini')
            ->assertJsonPath('ai.openai_vision_model', 'gpt-4o');

        $this->putJson('/api/admin/settings', [
            'ai' => [
                'openai_base_url' => 'https://api.openai.com/v1',
                'openai_api_token' => '',
            ],
        ])->assertOk();

        $this->assertSame(
            'sk-test-secret',
            app(ProductSettingsService::class)
                ->get(ProductSettingKey::OpenAiApiToken),
        );
    }
}
