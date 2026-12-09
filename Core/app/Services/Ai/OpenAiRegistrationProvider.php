<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\DTO\Ai\DesiredAppearanceExtractionResult;
use App\DTO\Ai\LocationResolutionResult;
use App\DTO\Ai\ProfileTextSynthesisResult;
use App\DTO\Ai\SoftTagsExtractionResult;
use App\Enums\ProductSettingKey;
use App\Enums\TagType;
use App\Services\Ai\Onboarding\Support\OnboardingAppearanceByGroupNormalizer;
use App\Services\Ai\Onboarding\Support\OnboardingStepDefaults;
use App\Services\Ai\Onboarding\Support\OnboardingSystemPromptResolver;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class OpenAiRegistrationProvider implements AiRegistrationProviderInterface
{
    public function __construct(
        private readonly ProductSettingsService $settings,
        private readonly OnboardingSystemPromptResolver $systemPrompts,
    ) {}

    public function resolveLocation(array $messages, array $context = []): LocationResolutionResult
    {
        $config = $this->resolveConfig();
        $systemPrompt = $this->buildLocationSystemPrompt($context);

        Log::info('ai.provider.resolve_location', ['provider' => 'openai', 'model' => $config['model']]);

        $payload = [
            'model' => $config['model'],
            'messages' => array_merge(
                [['role' => 'system', 'content' => $systemPrompt]],
                $messages,
            ),
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0,
        ];

        $response = Http::withToken($config['token'])
            ->timeout(60)
            ->post(rtrim($config['base_url'], '/').'/chat/completions', $payload)
            ->throw()
            ->json();

        $content = (string) ($response['choices'][0]['message']['content'] ?? '{}');
        $parsed = json_decode($content, true);

        if (! is_array($parsed)) {
            Log::warning('OpenAI location resolve returned non-JSON content', ['content' => $content]);

            return new LocationResolutionResult(locationValid: false);
        }

        return $this->parseLocationResolution($parsed);
    }

    public function synthesizeProfileSelfText(array $messages, array $context = []): ProfileTextSynthesisResult
    {
        return $this->synthesizeProfileTextField(
            $messages,
            $context,
            OnboardingStepDefaults::SYSTEM_PROMPT_PROFILE_TEXT_SELF_ANALYSIS,
            'self_text',
        );
    }

    public function synthesizeProfileDesiredText(array $messages, array $context = []): ProfileTextSynthesisResult
    {
        return $this->synthesizeProfileTextField(
            $messages,
            $context,
            OnboardingStepDefaults::SYSTEM_PROMPT_PROFILE_TEXT_DESIRED_ANALYSIS,
            'desired_text',
        );
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $context
     */
    private function synthesizeProfileTextField(
        array $messages,
        array $context,
        string $promptType,
        string $jsonKey,
    ): ProfileTextSynthesisResult {
        $config = $this->resolveConfig();
        $locale = (string) ($context['locale'] ?? 'fa');
        $placeholderContext = [
            'locale' => $locale,
            'language_rule' => $this->languageRule($locale),
            'display_name' => (string) ($context['display_name'] ?? ''),
            'gender' => (string) ($context['gender'] ?? ''),
            'collected_tags' => $context['collected_tags'] ?? [],
            'photo_summary' => $context['photo_summary'] ?? null,
            'self_tags' => $context['self_tags'] ?? ($context['collected_tags']['self'] ?? []),
            'desired_tags' => $context['desired_tags'] ?? ($context['collected_tags']['desired'] ?? []),
            'self_tags_list' => (string) ($context['self_tags_list'] ?? ''),
            'desired_tags_list' => (string) ($context['desired_tags_list'] ?? ''),
        ];
        $systemPrompt = $this->systemPrompts->renderForStep(
            $promptType,
            $this->stepDataFromContext($context),
            $locale,
            $placeholderContext,
        );

        Log::info('ai.provider.synthesize_profile_text', [
            'provider' => 'openai',
            'field' => $jsonKey,
        ]);

        $payload = [
            'model' => $config['model'],
            'messages' => array_merge(
                [['role' => 'system', 'content' => $systemPrompt]],
                $messages,
            ),
            'response_format' => ['type' => 'json_object'],
            'temperature' => 0.4,
        ];

        $response = Http::withToken($config['token'])
            ->timeout(60)
            ->post(rtrim($config['base_url'], '/').'/chat/completions', $payload)
            ->throw()
            ->json();

        $content = (string) ($response['choices'][0]['message']['content'] ?? '{}');
        $parsed = json_decode($content, true);

        if (! is_array($parsed)) {
            return new ProfileTextSynthesisResult;
        }

        $text = isset($parsed[$jsonKey]) ? trim((string) $parsed[$jsonKey]) : '';

        return new ProfileTextSynthesisResult(text: $text !== '' ? $text : null);
    }

    public function extractSelfSoftTags(array $messages, array $context = []): SoftTagsExtractionResult
    {
        $parsed = $this->completeJson(
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_SELF_SOFT,
            $messages,
            $this->softExtractPlaceholderContext($context),
            'extract_self_soft',
        );

        return new SoftTagsExtractionResult(
            tagIds: $this->parseCatalogTagIds($parsed['tag_ids'] ?? null, $context['catalog'] ?? []),
        );
    }

    public function extractDesiredAppearanceTags(array $messages, array $context = []): DesiredAppearanceExtractionResult
    {
        $parsed = $this->completeJson(
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE,
            $messages,
            [
                'locale' => (string) ($context['locale'] ?? 'fa'),
                'gender' => (string) ($context['gender'] ?? ''),
                'partner_gender' => (string) ($context['partner_gender'] ?? ''),
                'question' => (string) ($context['question'] ?? ''),
                'answer' => (string) ($context['answer'] ?? ''),
                'match_preview' => (string) ($context['match_preview'] ?? ''),
                'appearance_groups' => $context['appearance_groups'] ?? [],
            ],
            'extract_desired_appearance',
        );

        return new DesiredAppearanceExtractionResult(
            byGroup: OnboardingAppearanceByGroupNormalizer::normalize(
                is_array($parsed['by_group'] ?? null) ? $parsed['by_group'] : [],
                $context['appearance_groups'] ?? [],
            ),
        );
    }

    public function extractDesiredSoftTags(array $messages, array $context = []): SoftTagsExtractionResult
    {
        $placeholderContext = $this->softExtractPlaceholderContext($context);
        $placeholderContext['match_preview'] = (string) ($context['match_preview'] ?? '');

        $parsed = $this->completeJson(
            OnboardingStepDefaults::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT,
            $messages,
            $placeholderContext,
            'extract_desired_soft',
        );

        return new SoftTagsExtractionResult(
            tagIds: $this->parseCatalogTagIds($parsed['tag_ids'] ?? null, $context['catalog'] ?? []),
        );
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>
     */
    private function softExtractPlaceholderContext(array $context): array
    {
        return [
            'locale' => (string) ($context['locale'] ?? 'fa'),
            'gender' => (string) ($context['gender'] ?? ''),
            'question' => (string) ($context['question'] ?? ''),
            'answer' => (string) ($context['answer'] ?? ''),
            'catalog' => $context['catalog'] ?? [],
            'target_per_type' => (int) ($context['target_per_type'] ?? 3),
            'max_per_type' => (int) ($context['max_per_type'] ?? 5),
        ];
    }

    /**
     * @param  list<array{role: string, content: string}>  $messages
     * @param  array<string, mixed>  $placeholderContext
     * @return array<string, mixed>
     */
    private function completeJson(
        string $promptType,
        array $messages,
        array $placeholderContext,
        string $logKey,
    ): array {
        $config = $this->resolveConfig();
        $locale = (string) ($placeholderContext['locale'] ?? 'fa');
        $systemPrompt = $this->systemPrompts->renderForStep(
            $promptType,
            $this->stepDataFromContext($placeholderContext),
            $locale,
            $placeholderContext,
        );

        Log::info('ai.provider.'.$logKey, ['provider' => 'openai']);

        $response = Http::withToken($config['token'])
            ->timeout(60)
            ->post(rtrim($config['base_url'], '/').'/chat/completions', [
                'model' => $config['model'],
                'messages' => array_merge(
                    [['role' => 'system', 'content' => $systemPrompt]],
                    $this->normalizeMessagesForExtraction($messages),
                ),
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0,
            ])
            ->throw()
            ->json();

        $content = (string) ($response['choices'][0]['message']['content'] ?? '{}');
        $parsed = json_decode($content, true);

        return is_array($parsed) ? $parsed : [];
    }

    /**
     * @param  mixed  $rawIds
     * @param  list<array{id?: int}>  $catalog
     * @return list<int>
     */
    private function parseCatalogTagIds(mixed $rawIds, array $catalog): array
    {
        $allowed = [];
        foreach ($catalog as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            if ($id > 0) {
                $allowed[$id] = true;
            }
        }

        $ids = [];
        if (! is_array($rawIds)) {
            return [];
        }

        foreach ($rawIds as $raw) {
            $id = (int) $raw;
            if ($id <= 0 || ! isset($allowed[$id]) || in_array($id, $ids, true)) {
                if ($id > 0 && ! isset($allowed[$id])) {
                    Log::info('ai.provider.extract.drop_unknown_tag_id', ['tag_id' => $id]);
                }

                continue;
            }
            $ids[] = $id;
        }

        return $ids;
    }

    /**
     * @param  array<string, mixed>  $byGroup
     * @param  list<array{slug?: string, name?: string, selection_mode?: string, max?: int, options?: list<array{id?: int, name?: string}>}>  $groups
     * @return array<string, int|list<int>>
     */
    private function parseAppearanceByGroup(array $byGroup, array $groups): array
    {
        return OnboardingAppearanceByGroupNormalizer::normalize($byGroup, $groups);
    }

    /**
     * @param  list<array{role: string, content?: string, content_type?: string}>  $messages
     * @return list<array{role: string, content: string}>
     */
    private function normalizeMessagesForExtraction(array $messages): array
    {
        $normalized = [];
        foreach ($messages as $message) {
            $role = (string) ($message['role'] ?? 'user');
            $content = (string) ($message['content'] ?? '');
            if ($content === '' && ($message['content_type'] ?? '') === 'image') {
                $content = '[profile photo uploaded]';
            }
            if ($content === '') {
                continue;
            }
            $normalized[] = ['role' => $role, 'content' => $content];
        }

        return $normalized;
    }

    public function translateTag(string $name, TagType $type, array $targetLocales): array
    {
        $targetLocales = array_values(array_filter(
            $targetLocales,
            static fn ($locale): bool => is_string($locale) && $locale !== '',
        ));

        if ($targetLocales === []) {
            return [];
        }

        $config = $this->resolveConfig();

        $localeList = implode(', ', $targetLocales);
        $systemPrompt = <<<PROMPT
You translate a single dating-app profile tag from Persian into other languages.
The tag is a short adjectival or verbal descriptor of type "{$type->value}".
Translate it into these locales: {$localeList}.
Keep each translation a short, natural descriptor (no quotes, no extra words, no emojis).
Return JSON only: {"translations": {"<locale>": "<translation>"}}.
PROMPT;

        Log::info('ai.provider.translate_tag', ['provider' => 'openai', 'locales' => $targetLocales]);

        $response = Http::withToken($config['token'])
            ->timeout(45)
            ->post(rtrim($config['base_url'], '/').'/chat/completions', [
                'model' => $config['model'],
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $name],
                ],
                'response_format' => ['type' => 'json_object'],
                'temperature' => 0.2,
            ])
            ->throw()
            ->json();

        $content = (string) ($response['choices'][0]['message']['content'] ?? '{}');
        $parsed = json_decode($content, true);

        $translations = is_array($parsed['translations'] ?? null) ? $parsed['translations'] : [];

        $result = [];
        foreach ($targetLocales as $locale) {
            $value = trim((string) ($translations[$locale] ?? ''));
            if ($value !== '') {
                $result[$locale] = $value;
            }
        }

        return $result;
    }

    /** @return array{base_url: string, token: string, model: string, vision_model: string} */
    private function resolveConfig(): array
    {
        $baseUrl = (string) $this->settings->get(
            ProductSettingKey::OpenAiBaseUrl,
            config('nahsenas.openai.base_url', 'https://api.openai.com/v1'),
        );

        $token = (string) ($this->settings->get(ProductSettingKey::OpenAiApiToken)
            ?: config('nahsenas.openai.api_key', env('OPENAI_API_KEY', '')));

        if ($token === '') {
            throw new \RuntimeException('OpenAI API token is not configured.');
        }

        $model = (string) $this->settings->get(
            ProductSettingKey::OpenAiModel,
            config('nahsenas.openai.model', 'gpt-4o'),
        );

        $visionModel = (string) $this->settings->get(
            ProductSettingKey::OpenAiVisionModel,
            config('nahsenas.openai.vision_model', 'gpt-4o'),
        );

        return [
            'base_url' => $baseUrl !== '' ? $baseUrl : 'https://api.openai.com/v1',
            'token' => $token,
            'model' => $model !== '' ? $model : 'gpt-4o',
            'vision_model' => $visionModel !== '' ? $visionModel : 'gpt-4o',
        ];
    }

    private function languageRule(string $locale): string
    {
        return $locale === 'fa'
            ? 'Always write the profile blurb in warm conversational Persian (محاوره‌ای). Never sound technical — never say you saved data, tags, or profile fields.'
            : "Write the profile blurb warmly in the user's language. Never mention saving data or tags.";
    }

    /** @param  array<string, mixed>  $context */
    private function buildLocationSystemPrompt(array $context): string
    {
        $locale = (string) ($context['locale'] ?? 'fa');
        $placeholderContext = [
            'locale' => $locale,
            'user_country' => (string) ($context['user_country'] ?? ''),
            'iran_provinces_hint' => $context['iran_provinces_hint'] ?? null,
            'location_catalog' => $context['location_catalog'] ?? null,
            'iran_cities_catalog' => $context['iran_cities_catalog'] ?? null,
        ];

        return $this->systemPrompts->renderForStep(
            OnboardingStepDefaults::SYSTEM_PROMPT_LOCATION,
            $this->stepDataFromContext($context),
            $locale,
            $placeholderContext,
        );
    }

    /**
     * @param  array<string, mixed>  $parsed
     */
    private function parseLocationResolution(array $parsed): LocationResolutionResult
    {
        $locationValid = (bool) ($parsed['location_valid'] ?? false);

        $location = [
            'country_name' => trim((string) ($parsed['country_name'] ?? '')),
            'city_name' => trim((string) ($parsed['city_name'] ?? '')),
            'province_name' => trim((string) ($parsed['province_name'] ?? '')),
            'province_id' => (int) ($parsed['province_id'] ?? 0),
            'city_id' => (int) ($parsed['city_id'] ?? 0),
        ];

        if (! $locationValid) {
            return new LocationResolutionResult(
                locationValid: false,
                location: [
                    'country_name' => '',
                    'city_name' => '',
                    'province_name' => '',
                    'province_id' => 0,
                    'city_id' => 0,
                ],
            );
        }

        return new LocationResolutionResult(locationValid: true, location: $location);
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, mixed>|null
     */
    private function stepDataFromContext(array $context): ?array
    {
        $stepData = $context['step_data'] ?? null;

        return is_array($stepData) ? $stepData : null;
    }
}
