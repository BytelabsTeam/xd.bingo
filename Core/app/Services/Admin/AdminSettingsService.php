<?php

namespace App\Services\Admin;

use App\Enums\ProductSettingKey;
use App\Enums\ReferralAwardTrigger;
use App\Http\Resources\AdminSettingsResource;
use App\Services\Settings\ProductSettingsService;

class AdminSettingsService
{
    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    public function get(): AdminSettingsResource
    {
        $grouped = $this->settings->groupedWithAi();
        $grouped['referral'] = $this->normalizeReferralGroup($grouped['referral'] ?? []);
        $grouped['ai'] = $this->maskAiGroup($grouped['ai'] ?? []);

        return new AdminSettingsResource($grouped);
    }

    /** @param  array<string, mixed>  $data */
    public function update(array $data): AdminSettingsResource
    {
        $flat = [];

        foreach (['onboarding', 'referral', 'discovery', 'matching', 'economy', 'integration', 'chat', 'games', 'ai'] as $group) {
            if (! isset($data[$group]) || ! is_array($data[$group])) {
                continue;
            }

            foreach ($data[$group] as $key => $value) {
                if ($group === 'ai' && $key === ProductSettingKey::OpenAiApiToken->value) {
                    if ($value === null || $value === '' || $value === '********') {
                        continue;
                    }
                }

                $flat[$key] = $value;
            }
        }

        if ($flat !== []) {
            $this->settings->setMany($flat);
        }

        return $this->get();
    }

    /** @param  array<string, mixed>  $ai */
    private function maskAiGroup(array $ai): array
    {
        $token = $ai[ProductSettingKey::OpenAiApiToken->value] ?? null;
        $ai[ProductSettingKey::OpenAiApiToken->value] = ($token !== null && $token !== '') ? '********' : null;
        $ai['openai_api_token_configured'] = $token !== null && $token !== '';

        return $ai;
    }

    /** @param  array<string, mixed>  $referral */
    private function normalizeReferralGroup(array $referral): array
    {
        $templates = is_array($referral[ProductSettingKey::ReferralShareUrlTemplates->value] ?? null)
            ? $referral[ProductSettingKey::ReferralShareUrlTemplates->value]
            : [];

        $referral[ProductSettingKey::ReferralShareUrlTemplates->value] = array_merge(
            [
                'Web' => '{app_url}/invite/{code}',
                'Telegram' => '',
                'Bale' => '',
                'Rubika' => '',
            ],
            $templates,
        );

        $trigger = $referral[ProductSettingKey::ReferralAwardTrigger->value] ?? null;
        if (! is_string($trigger) || $trigger === '') {
            $referral[ProductSettingKey::ReferralAwardTrigger->value] = ReferralAwardTrigger::OnboardingCompleted->value;
        }

        return $referral;
    }
}
