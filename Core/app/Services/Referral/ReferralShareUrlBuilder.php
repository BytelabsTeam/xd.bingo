<?php

namespace App\Services\Referral;

use App\Enums\Platform;
use App\Enums\ProductSettingKey;
use App\Models\User;
use App\Services\Settings\ProductSettingsService;

class ReferralShareUrlBuilder
{
    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    /**
     * @return array<string, string>
     */
    public function buildAllForUser(User $user): array
    {
        $templates = $this->resolvedTemplates();
        $urls = [];

        foreach (Platform::cases() as $platform) {
            $url = $this->buildFromTemplate($templates[$platform->value] ?? '', $user->referral_code);
            if ($url !== null) {
                $urls[$platform->value] = $url;
            }
        }

        return $urls;
    }

    public function buildForPlatform(User $user, ?Platform $platform): ?string
    {
        if ($platform === null) {
            return $this->buildFromTemplate(
                $this->resolvedTemplates()[Platform::Web->value] ?? '',
                $user->referral_code,
            );
        }

        $template = $this->resolvedTemplates()[$platform->value] ?? '';

        return $this->buildFromTemplate($template, $user->referral_code)
            ?? $this->buildFromTemplate(
                $this->resolvedTemplates()[Platform::Web->value] ?? '',
                $user->referral_code,
            );
    }

    private function buildFromTemplate(string $template, string $referralCode): ?string
    {
        $template = trim($template);
        if ($template === '' || ! str_contains($template, '{code}')) {
            return null;
        }

        return str_replace(
            ['{code}', '{app_url}'],
            [$referralCode, rtrim((string) config('app.url'), '/')],
            $template,
        );
    }

    /**
     * @return array<string, string>
     */
    private function resolvedTemplates(): array
    {
        $stored = $this->settings->getArray(ProductSettingKey::ReferralShareUrlTemplates, []);
        $defaults = [
            Platform::Web->value => '{app_url}/invite/{code}',
            Platform::Telegram->value => '',
            Platform::Bale->value => '',
            Platform::Rubika->value => '',
        ];

        $merged = array_merge($defaults, $stored);

        return array_map(static fn ($value) => is_string($value) ? $value : '', $merged);
    }
}
