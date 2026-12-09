<?php

namespace App\Services\Admin;

use App\Enums\AiOnboardingStepKind;
use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Models\AiOnboardingStep;
use App\Services\Ai\Onboarding\OnboardingStepRegistry;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use App\Services\Ai\Onboarding\Support\OnboardingSystemPromptResolver;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Database\Eloquent\Collection;

class AdminAiOnboardingService
{
    public function __construct(
        private readonly OnboardingStepRegistry $stepRegistry,
        private readonly OnboardingSystemPromptResolver $systemPrompts,
        private readonly ProductSettingsService $settings,
    ) {}


    /** @return Collection<int, AiOnboardingStep> */
    public function listSteps(): Collection
    {
        $byKey = AiOnboardingStep::query()->get()->keyBy('key');
        $ordered = new Collection;

        foreach (OnboardingStepDefaults::defaultSteps() as $default) {
            $row = $byKey->get($default['key']);
            if ($row instanceof AiOnboardingStep) {
                $ordered->push($row);
            }
        }

        return $ordered;
    }

    /** @param  array<string, mixed>  $data */
    public function updateStep(AiOnboardingStep $step, array $data): AiOnboardingStep
    {
        $allowed = [
            'tag_type',
            'tag_types',
            'assignment_type',
            'title',
            'prompts',
            'hardcoded_messages',
            'extraction_config',
        ];
        $data = array_intersect_key($data, array_flip($allowed));

        if (array_key_exists('title', $data)) {
            $data['title'] = $this->normalizeTitle($data['title']);
        }

        if (isset($data['extraction_config']) && is_array($data['extraction_config'])) {
            $data['extraction_config'] = array_intersect_key(
                $data['extraction_config'],
                array_flip(['auto_advance', 'min_required', 'candidate_count', 'quick_replies']),
            );
        }

        $step->fill($data)->save();
        $this->stepRegistry->flushCache();

        return $step->refresh();
    }

    /** @return array<string, mixed> */
    public function getSystemPrompts(): array
    {
        $guide = OnboardingStepDefaults::placeholderGuide()['system_prompts'] ?? [];
        $out = [];
        foreach (OnboardingStepDefaults::systemPromptTypes() as $type) {
            $key = $this->systemPrompts->settingKeyFor($type);
            $stored = $key !== null ? $this->settings->get($key) : null;

            $out[$type] = [
                'value' => is_string($stored) && trim($stored) !== '' ? $stored : null,
                'is_default' => ! (is_string($stored) && trim($stored) !== ''),
                'default' => OnboardingStepDefaults::defaultSystemPrompt($type),
                'placeholders' => $guide[$type] ?? [],
            ];
        }

        return $out;
    }

    /** @param  array<string, mixed>  $data */
    public function updateSystemPrompts(array $data): array
    {
        $map = [
            'location' => ProductSettingKey::AiSystemPromptLocation,
            'extract_self_soft' => ProductSettingKey::AiSystemPromptExtractSelfSoft,
            'extract_desired_appearance' => ProductSettingKey::AiSystemPromptExtractDesiredAppearance,
            'extract_desired_soft' => ProductSettingKey::AiSystemPromptExtractDesiredSoft,
            'profile_text_self_analysis' => ProductSettingKey::AiSystemPromptProfileTextSelfAnalysis,
            'profile_text_desired_analysis' => ProductSettingKey::AiSystemPromptProfileTextDesiredAnalysis,
        ];

        $payload = [];
        foreach ($map as $field => $settingKey) {
            if (! array_key_exists($field, $data)) {
                continue;
            }
            $value = $data[$field];
            $payload[$settingKey->value] = $value === '' ? null : $value;
        }

        if ($payload !== []) {
            $this->settings->setMany($payload);
        }

        return $this->getSystemPrompts();
    }

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        $guide = OnboardingStepDefaults::placeholderGuide();

        return [
            'steps' => OnboardingStepDefaults::defaultSteps(),
            'system_prompts' => array_combine(
                OnboardingStepDefaults::systemPromptTypes(),
                array_map(
                    fn (string $type) => [
                        'template' => OnboardingStepDefaults::defaultSystemPrompt($type),
                        'placeholders' => $guide['system_prompts'][$type] ?? [],
                    ],
                    OnboardingStepDefaults::systemPromptTypes(),
                ),
            ),
            'placeholder_guide' => $guide,
            'opening' => OnboardingStepDefaults::defaultOpening(),
            'transition_to_location' => OnboardingStepDefaults::defaultTransitionToLocation(),
        ];
    }

    /** @return array<string, mixed> */
    public function preview(
        string $stepKey,
        string $locale,
        ?string $field,
        ?string $sampleName,
        ?int $sampleEstimate,
    ): array {
        $step = $this->stepRegistry->findByKey($stepKey);
        if ($step === null) {
            throw new BusinessRuleException(
                'Onboarding step not found.',
                ApiErrorCode::AiOnboardingStepNotFound,
            );
        }

        $kind = (string) ($step['kind'] ?? '');

        $resolvedField = $field ?? $this->defaultPreviewField($kind);
        $template = $this->stepRegistry->prompt($step, $resolvedField, $locale);
        if (trim($template) === '' && $field !== null) {
            $resolvedField = $this->defaultPreviewField($kind);
            $template = $this->stepRegistry->prompt($step, $resolvedField, $locale);
        }

        $rendered = str_replace(
            ['{{name}}', '{{estimate}}'],
            [$sampleName ?? 'Sara', (string) ($sampleEstimate ?? 250)],
            $template,
        );

        return [
            'step_key' => $stepKey,
            'kind' => $kind,
            'preview_mode' => 'copy',
            'field' => $resolvedField,
            'locale' => $locale,
            'template' => $template,
            'rendered' => $rendered,
            'step_instructions' => null,
        ];
    }

    private function defaultPreviewField(string $kind): string
    {
        return match ($kind) {
            AiOnboardingStepKind::BaseDataDisplayName->value,
            AiOnboardingStepKind::BaseDataGender->value,
            AiOnboardingStepKind::BaseDataBirthDate->value,
            AiOnboardingStepKind::LookingFor->value,
            AiOnboardingStepKind::Location->value,
            AiOnboardingStepKind::TagCollection->value => 'ask',
            AiOnboardingStepKind::OwnTagAppearance->value => 'intro',
            AiOnboardingStepKind::MatchPreview->value => 'estimate',
            AiOnboardingStepKind::Photo->value => 'intro',
            AiOnboardingStepKind::BehaviorSynthesis->value => 'wrap_up',
            AiOnboardingStepKind::Confirm->value => 'followup',
            AiOnboardingStepKind::HardcodedMessage->value => 'ask',
            default => 'ask',
        };
    }

    /**
     * @param  mixed  $title
     * @return array{fa: string, en: string}|null
     */
    private function normalizeTitle(mixed $title): ?array
    {
        if ($title === null) {
            return null;
        }

        if (! is_array($title)) {
            return null;
        }

        $fa = isset($title['fa']) && is_string($title['fa']) ? trim($title['fa']) : '';
        $en = isset($title['en']) && is_string($title['en']) ? trim($title['en']) : '';

        if ($fa === '' && $en === '') {
            return null;
        }

        return ['fa' => $fa, 'en' => $en];
    }
}
