<?php

namespace Tests\Unit\Ai;

use App\Enums\ProductSettingKey;
use App\Services\Ai\OpenAiCompatibleCredentials;
use App\Services\Settings\ProductSettingsService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenAiCompatibleCredentialsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_iranrouter_provider_uses_preset_when_admin_still_has_stock_openai_url(): void
    {
        config([
            'nahsenas.ai_provider' => 'iranrouter',
            'nahsenas.llm_presets.iranrouter' => [
                'base_url' => 'https://iranrouter.net/api/v1',
                'api_key' => 'ir-test-key',
                'model' => 'deepseek-flash',
                'vision_model' => 'openai/gpt-4o',
            ],
        ]);

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::OpenAiBaseUrl->value => 'https://api.openai.com/v1',
            ProductSettingKey::OpenAiApiToken->value => null,
            ProductSettingKey::OpenAiModel->value => 'gpt-4o',
            ProductSettingKey::OpenAiVisionModel->value => 'gpt-4o',
        ]);

        $resolved = app(OpenAiCompatibleCredentials::class)->resolve();

        $this->assertSame('iranrouter', $resolved['provider']);
        $this->assertSame('https://iranrouter.net/api/v1', $resolved['base_url']);
        $this->assertSame('ir-test-key', $resolved['token']);
        $this->assertSame('deepseek-flash', $resolved['model']);
        $this->assertSame('openai/gpt-4o', $resolved['vision_model']);
    }

    public function test_admin_custom_base_url_wins_over_iranrouter_preset(): void
    {
        config([
            'nahsenas.ai_provider' => 'iranrouter',
            'nahsenas.llm_presets.iranrouter' => [
                'base_url' => 'https://iranrouter.net/api/v1',
                'api_key' => 'ir-preset',
                'model' => 'deepseek-flash',
                'vision_model' => 'openai/gpt-4o',
            ],
        ]);

        app(ProductSettingsService::class)->setMany([
            ProductSettingKey::OpenAiBaseUrl->value => 'https://iranrouter.net/api/v1',
            ProductSettingKey::OpenAiApiToken->value => 'ir-from-admin',
            ProductSettingKey::OpenAiModel->value => 'openai/gpt-4o-mini',
            ProductSettingKey::OpenAiVisionModel->value => 'openai/gpt-4o',
        ]);

        $resolved = app(OpenAiCompatibleCredentials::class)->resolve();

        $this->assertSame('https://iranrouter.net/api/v1', $resolved['base_url']);
        $this->assertSame('ir-from-admin', $resolved['token']);
        $this->assertSame('openai/gpt-4o-mini', $resolved['model']);
    }

    public function test_uses_llm_provider_recognizes_openai_compatible_names(): void
    {
        $this->assertTrue(OpenAiCompatibleCredentials::usesLlmProvider('openai'));
        $this->assertTrue(OpenAiCompatibleCredentials::usesLlmProvider('iranrouter'));
        $this->assertTrue(OpenAiCompatibleCredentials::usesLlmProvider('deepseek'));
        $this->assertFalse(OpenAiCompatibleCredentials::usesLlmProvider('log'));
    }
}
