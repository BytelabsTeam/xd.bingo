<?php

namespace App\Services\Ai;

use App\Enums\ProductSettingKey;
use App\Services\Settings\ProductSettingsService;

/**
 * Resolves OpenAI-compatible chat credentials for openai / DeepSeek / IranRouter.
 *
 * Admin product settings win when set to a non-stock endpoint. When
 * NAHSENAS_AI_PROVIDER is iranrouter or deepseek and the stored base URL is still
 * the stock OpenAI URL (or empty), the active provider preset from config is used
 * so a provider switch via .env works without re-seeding admin settings.
 */
class OpenAiCompatibleCredentials
{
    private const STOCK_OPENAI_BASE = 'https://api.openai.com/v1';

    /** @var list<string> */
    public const LLM_PROVIDERS = ['openai', 'iranrouter', 'deepseek'];

    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    public static function usesLlmProvider(?string $provider = null): bool
    {
        $provider ??= (string) config('nahsenas.ai_provider', 'log');

        return in_array($provider, self::LLM_PROVIDERS, true);
    }

    /** @return array{provider: string, base_url: string, token: string, model: string, vision_model: string} */
    public function resolve(): array
    {
        $provider = (string) config('nahsenas.ai_provider', 'log');
        $presetKey = self::usesLlmProvider($provider) ? $provider : 'openai';
        /** @var array{base_url?: string, api_key?: string, model?: string, vision_model?: string} $preset */
        $preset = (array) config("nahsenas.llm_presets.{$presetKey}", config('nahsenas.openai', []));

        $storedBase = rtrim((string) $this->settings->get(
            ProductSettingKey::OpenAiBaseUrl,
            '',
        ), '/');
        $storedToken = (string) ($this->settings->get(ProductSettingKey::OpenAiApiToken) ?: '');
        $storedModel = (string) $this->settings->get(ProductSettingKey::OpenAiModel, '');
        $storedVision = (string) $this->settings->get(ProductSettingKey::OpenAiVisionModel, '');

        $usePresetEndpoint = in_array($presetKey, ['iranrouter', 'deepseek'], true)
            && ($storedBase === '' || $storedBase === self::STOCK_OPENAI_BASE);

        $baseUrl = $usePresetEndpoint
            ? (string) ($preset['base_url'] ?? self::STOCK_OPENAI_BASE)
            : ($storedBase !== '' ? $storedBase : (string) ($preset['base_url'] ?? self::STOCK_OPENAI_BASE));

        $model = $usePresetEndpoint
            ? (string) ($preset['model'] ?? 'gpt-4o')
            : ($storedModel !== '' ? $storedModel : (string) ($preset['model'] ?? 'gpt-4o'));

        $visionModel = $usePresetEndpoint
            ? (string) ($preset['vision_model'] ?? $model)
            : ($storedVision !== '' ? $storedVision : (string) ($preset['vision_model'] ?? $model));

        $token = $storedToken !== ''
            ? $storedToken
            : (string) ($preset['api_key'] ?? '');

        return [
            'provider' => $presetKey,
            'base_url' => rtrim($baseUrl, '/') !== '' ? rtrim($baseUrl, '/') : self::STOCK_OPENAI_BASE,
            'token' => $token,
            'model' => $model !== '' ? $model : 'gpt-4o',
            'vision_model' => $visionModel !== '' ? $visionModel : 'gpt-4o',
        ];
    }

    /** @return array{provider: string, base_url: string, token: string, model: string, vision_model: string} */
    public function resolveOrFail(): array
    {
        $config = $this->resolve();

        if ($config['token'] === '') {
            $hint = match ($config['provider']) {
                'iranrouter' => 'Set IRANROUTER_API_KEY or Admin → Settings → AI token.',
                'deepseek' => 'Set DEEPSEEK_API_KEY or Admin → Settings → AI token.',
                default => 'Set OPENAI_API_KEY or Admin → Settings → AI token.',
            };

            throw new \RuntimeException("LLM API token is not configured. {$hint}");
        }

        return $config;
    }
}
