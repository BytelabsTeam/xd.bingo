<?php

namespace App\Services\Ai\Onboarding\Support;

use App\Enums\AiOnboardingStepKind;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;

/**
 * Single source of truth for the baked-in defaults of every onboarding step
 * and every LLM system prompt. Admin overrides live in `ai_onboarding_steps`
 * (per-step prompts) and `product_settings` (system prompts); when no override
 * is set the registry/system-prompt resolver falls back here.
 */
final class OnboardingStepDefaults
{
    public const SYSTEM_PROMPT_LOCATION = 'location';

    public const SYSTEM_PROMPT_EXTRACT_SELF_SOFT = 'extract_self_soft';

    public const SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE = 'extract_desired_appearance';

    public const SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT = 'extract_desired_soft';

    public const SYSTEM_PROMPT_PROFILE_TEXT_SELF_ANALYSIS = 'profile_text_self_analysis';

    public const SYSTEM_PROMPT_PROFILE_TEXT_DESIRED_ANALYSIS = 'profile_text_desired_analysis';

    /**
     * Canonical static onboarding flow (code-owned structure).
     * DB stores editable overlays (title/prompts/tag_types/…).
     * `single_question_only` is code-only — not stored in DB.
     *
     * @return list<array<string, mixed>>
     */
    public static function defaultSteps(): array
    {
        /** @var list<array<string, mixed>> $steps */
        $steps = require __DIR__.'/onboarding_default_steps.php';

        return array_map(static function (array $step): array {
            $key = (string) ($step['key'] ?? '');
            if ($key !== '' && ! isset($step['title'])) {
                $step['title'] = self::defaultTitle($key);
            }

            return $step;
        }, $steps);
    }

    /**
     * Admin-facing display titles (fa/en). Machine `key` stays immutable.
     *
     * @return array{fa: string, en: string}|null
     */
    public static function defaultTitle(string $key): ?array
    {
        return self::defaultTitles()[$key] ?? null;
    }

    /**
     * @return array<string, array{fa: string, en: string}>
     */
    public static function defaultTitles(): array
    {
        return [
            'base_data_display_name' => ['fa' => 'نام نمایشی', 'en' => 'Display name'],
            'base_data_gender' => ['fa' => 'جنسیت', 'en' => 'Gender'],
            'base_data_birth_date' => ['fa' => 'تاریخ تولد', 'en' => 'Birth date'],
            'location' => ['fa' => 'مکان', 'en' => 'Location'],
            'startConversionAfterLocation' => ['fa' => 'شروع گفتگو', 'en' => 'Start conversation'],
            'looking_for' => ['fa' => 'دنبال چی می‌گردی', 'en' => 'Looking for'],
            'self_appearance' => ['fa' => 'ظاهر خودم', 'en' => 'Own appearance'],
            'self_tags_life_values' => ['fa' => 'زندگی و ارزش‌های من', 'en' => 'My life & values'],
            'desired_tags_appearance' => ['fa' => 'ظاهر پارتنر', 'en' => 'Partner appearance'],
            'desired_tags_preferences' => ['fa' => 'ترجیحات پارتنر', 'en' => 'Partner preferences'],
            'photo' => ['fa' => 'عکس', 'en' => 'Photo'],
            'match_preview' => ['fa' => 'پیش‌نمایش مچ', 'en' => 'Match preview'],
            'behavior_synthesis' => ['fa' => 'سنتز رفتار', 'en' => 'Behavior synthesis'],
            'confirm' => ['fa' => 'تأیید', 'en' => 'Confirm'],
        ];
    }

    /**
     * Self tag_collection blocks in the locked production flow.
     *
     * @return list<array{key: string, tag_types: list<string>}>
     */
    public static function defaultSelfTagBlocks(): array
    {
        return [
            [
                'key' => 'self_tags_life_values',
                'tag_types' => [
                    TagType::Personality->value,
                    TagType::Habits->value,
                    TagType::Lifestyle->value,
                    TagType::Interests->value,
                    TagType::Values->value,
                ],
            ],
        ];
    }

    /**
     * Desired tag_collection blocks in the locked production flow.
     *
     * @return list<array{key: string, tag_types: list<string>}>
     */
    public static function defaultDesiredTagBlocks(): array
    {
        return [
            [
                'key' => 'desired_tags_appearance',
                'tag_types' => [TagType::Appearance->value],
            ],
            [
                'key' => 'desired_tags_preferences',
                'tag_types' => [
                    TagType::Personality->value,
                    TagType::Habits->value,
                    TagType::Lifestyle->value,
                    TagType::Interests->value,
                    TagType::Values->value,
                ],
            ],
        ];
    }

    /** @return array<string, array{fa: string, en: string}> */
    public static function defaultTagBlockAskPrompts(): array
    {
        $asks = [];
        foreach (self::defaultSteps() as $step) {
            if (($step['kind'] ?? '') !== AiOnboardingStepKind::TagCollection->value) {
                continue;
            }
            $ask = $step['prompts']['ask'] ?? null;
            if (is_array($ask)) {
                $asks[(string) $step['key']] = $ask;
            }
        }

        return $asks;
    }

    /**
     * Preset reply chips for tag_collection steps (admin-editable via extraction_config).
     *
     * @return array<string, list<array{id: string, fa: string, en: string}>>
     */
    public static function defaultTagBlockChoiceOptions(): array
    {
        $options = [];
        foreach (array_keys(self::defaultTagBlockAskPrompts()) as $key) {
            $options[$key] = [];
        }

        return $options;
    }

    /** @return array<string, string> */
    public static function defaultTagInstructions(TagType $type, TagAssignmentType $assignment): array
    {
        $angle = match ($type) {
            TagType::Personality => [
                'fa' => 'با یک سوال موقعیتی، انرژی اجتماعی، شوخ‌طبعی یا عمق صحبت‌های فرد رو بفهم.',
                'en' => 'Explore social energy, humor, depth-of-conversation through one situational question.',
            ],
            TagType::Habits => [
                'fa' => 'با یک سوال جزئی، روتین‌ها، نظم و ریتم روزانه رو بکش بیرون.',
                'en' => 'Surface daily routines, discipline, and rhythms through one specific question.',
            ],
            TagType::Lifestyle => [
                'fa' => 'سرعت زندگی، آخر هفته‌ها یا ماجراجویی در برابر آرامش رو با یک سوال زنده بسنج.',
                'en' => 'Probe pace of life, weekends, adventure-vs-calm with one vivid question.',
            ],
            TagType::Interests => [
                'fa' => 'سرگرمی‌ها، رسانه‌ها و چیزی که فرد توش غرق میشه رو با یک سوال خاص پیدا کن.',
                'en' => 'Discover hobbies, media, what they lose track of time doing — one specific question.',
            ],
            TagType::Values => [
                'fa' => 'با یک سوال هدفمند خط قرمزها یا اولویت‌های فرد در رابطه رو در بیار.',
                'en' => 'Surface deal-breakers or relationship priorities with one focused question.',
            ],
            TagType::Appearance => [
                'fa' => 'استایل و انرژی ظاهری مورد علاقه رو با یک سوال محترمانه بپرس.',
                'en' => 'Ask one tasteful, non-creepy question about preferred style or visual energy.',
            ],
            default => ['fa' => '', 'en' => ''],
        };

        if ($assignment === TagAssignmentType::Desired) {
            $angle['fa'] = 'درباره‌ی پارتنر ایده‌آل (نه خود کاربر): '.$angle['fa'];
            $angle['en'] = "About the user's ideal partner (NOT the user themselves): ".$angle['en'];
        } else {
            $angle['fa'] = 'درباره‌ی خود کاربر: '.$angle['fa'];
            $angle['en'] = 'About the user themselves: '.$angle['en'];
        }

        return $angle;
    }

    /** @return array<string, string> */
    public static function defaultTagRestartOpening(): array
    {
        return [
            'fa_known' => 'سلام {{name}}! می‌خوای تگ‌هات رو از اول تنظیم کنی. اسم، شهر و عکست همون قبلی می‌مونه — فقط چند سوال درباره‌ی خودت و همسرت می‌پرسم.',
            'en_known' => 'Hi {{name}}! You are updating your tags from scratch. Your name, city, and photos stay the same — I will ask a few questions about you and your ideal match.',
            'fa_unknown' => 'سلام! می‌خوای تگ‌هات رو از اول تنظیم کنی. اطلاعات پایه و عکست همون قبلی می‌مونه — فقط چند سوال درباره‌ی خودت و همسرت می‌پرسم.',
            'en_unknown' => 'Hi! You are updating your tags from scratch. Your basic info and photos stay the same — I will ask a few questions about you and your ideal match.',
        ];
    }

    /** @return array<string, string> */
    public static function defaultOpening(): array
    {
        return [
            'fa_known' => 'کدوم شهر زندگی می‌کنی؟ (اگه خارج از ایران هستی، کشورت رو هم بگو)',
            'en_known' => 'Hi {{name}}! Which city do you live in? (Include your country if outside Iran)',
            'fa_unknown' => 'سلام! 😊 خوش اومدی. برای شروع، اسمی که دوست داری توی پروفایلت بیاد رو بهم بگو.',
            'en_unknown' => 'Hi! 😊 Welcome. To kick things off, what name would you like on your profile?',
        ];
    }

    /** @return array<string, string> */
    public static function defaultTransitionToLocation(): array
    {
        return [
            'fa' => 'مرسی! 😊 حالا بگو کدوم شهر زندگی می‌کنی؟ (اگه خارج از ایران هستی، کشورت رو هم بگو)',
            'en' => 'Thanks! 😊 Now tell me which city you live in (include your country if outside Iran).',
        ];
    }

    /**
     * Default system prompts. Each is a single string template with `{{placeholders}}`
     * rendered before being sent to the model.
     */
    public static function defaultSystemPrompt(string $type): string
    {
        /** @var array<string, string> $prompts */
        static $prompts = null;
        if ($prompts === null) {
            $prompts = require __DIR__.'/onboarding_default_system_prompts.php';
        }

        return $prompts[$type] ?? '';
    }

    /** @return list<string> */
    public static function systemPromptTypes(): array
    {
        return [
            self::SYSTEM_PROMPT_LOCATION,
            self::SYSTEM_PROMPT_EXTRACT_SELF_SOFT,
            self::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE,
            self::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT,
            self::SYSTEM_PROMPT_PROFILE_TEXT_SELF_ANALYSIS,
            self::SYSTEM_PROMPT_PROFILE_TEXT_DESIRED_ANALYSIS,
        ];
    }

    /** @return array<string, list<string>> */
    public static function systemPromptPlaceholders(): array
    {
        return [
            self::SYSTEM_PROMPT_LOCATION => [
                'locale', 'user_country', 'iran_provinces_hint', 'location_catalog', 'iran_cities_catalog',
            ],
            self::SYSTEM_PROMPT_EXTRACT_SELF_SOFT => [
                'locale', 'gender', 'question', 'answer', 'catalog',
                'target_per_type', 'max_per_type',
            ],
            self::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE => [
                'locale', 'gender', 'partner_gender', 'question', 'answer', 'match_preview', 'appearance_groups',
            ],
            self::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT => [
                'locale', 'gender', 'question', 'answer', 'match_preview', 'catalog',
                'target_per_type', 'max_per_type',
            ],
            self::SYSTEM_PROMPT_PROFILE_TEXT_SELF_ANALYSIS => [
                'locale', 'display_name', 'gender', 'language_rule', 'photo_summary',
                'collected_tags', 'self_tags', 'self_tags_list',
            ],
            self::SYSTEM_PROMPT_PROFILE_TEXT_DESIRED_ANALYSIS => [
                'locale', 'display_name', 'gender', 'language_rule', 'photo_summary',
                'collected_tags', 'desired_tags', 'desired_tags_list',
            ],
        ];
    }

    /** @return list<string> */
    public static function systemPromptTypesForKind(string $kind): array
    {
        return match ($kind) {
            AiOnboardingStepKind::Location->value => [self::SYSTEM_PROMPT_LOCATION],
            AiOnboardingStepKind::TagCollection->value => [
                self::SYSTEM_PROMPT_EXTRACT_SELF_SOFT,
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE,
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT,
            ],
            AiOnboardingStepKind::MatchPreview->value => [
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE,
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT,
            ],
            AiOnboardingStepKind::BehaviorSynthesis->value => [
                self::SYSTEM_PROMPT_EXTRACT_SELF_SOFT,
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE,
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT,
            ],
            default => [],
        };
    }

    /**
     * Placeholder metadata for admin template editor guide modal.
     *
     * @return array{
     *     system_prompts: array<string, list<array{key: string, example: mixed}>>,
     *     step_copy: list<array{key: string, example: mixed}>
     * }
     */
    public static function placeholderGuide(): array
    {
        $collectedTagsExample = [
            'self' => [['name' => 'اجتماعی', 'type' => 'Personality']],
            'desired' => [['name' => 'ورزشکار', 'type' => 'Lifestyle']],
        ];

        return [
            'system_prompts' => [
                self::SYSTEM_PROMPT_LOCATION => [
                    ['key' => 'locale', 'example' => 'fa'],
                    ['key' => 'user_country', 'example' => 'ایران'],
                    ['key' => 'iran_provinces_hint', 'example' => [['id' => 1, 'name' => 'تهران']]],
                    ['key' => 'location_catalog', 'example' => ['countries' => [['id' => 1, 'name' => 'ایران']]]],
                    ['key' => 'iran_cities_catalog', 'example' => [['city_id' => 1, 'city_name' => 'تهران', 'province_id' => 1, 'province_name' => 'تهران']]],
                ],
                self::SYSTEM_PROMPT_EXTRACT_SELF_SOFT => [
                    ['key' => 'locale', 'example' => 'fa'],
                    ['key' => 'gender', 'example' => 'Female'],
                    ['key' => 'question', 'example' => 'خودت چه جور آدمی هستی؟'],
                    ['key' => 'answer', 'example' => 'اجتماعی‌ام و اهل ورزش'],
                    ['key' => 'catalog', 'example' => [['id' => 12, 'name' => 'اجتماعی', 'type' => 'Personality']]],
                    ['key' => 'target_per_type', 'example' => 3],
                    ['key' => 'max_per_type', 'example' => 5],
                ],
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_APPEARANCE => [
                    ['key' => 'locale', 'example' => 'fa'],
                    ['key' => 'gender', 'example' => 'Female'],
                    ['key' => 'partner_gender', 'example' => 'Male'],
                    ['key' => 'question', 'example' => 'ظاهر پارتنر برات چطور باشه؟'],
                    ['key' => 'answer', 'example' => 'قد بلند و تیپ اسپرت'],
                    ['key' => 'match_preview', 'example' => "Candidate #1 (user_id=12) [liked]\nReason: قیافه‌ش قشنگ بود\nSelf appearance tags: قد بلند (id=3)\nSelf soft tags: اجتماعی (id=12, Personality)"],
                    ['key' => 'appearance_groups', 'example' => [['slug' => 'height', 'selection_mode' => 'single', 'max' => 1, 'options' => [['id' => 12, 'name' => 'قد بلند']]]]],
                ],
                self::SYSTEM_PROMPT_EXTRACT_DESIRED_SOFT => [
                    ['key' => 'locale', 'example' => 'fa'],
                    ['key' => 'gender', 'example' => 'Female'],
                    ['key' => 'question', 'example' => 'تو پارتنر دنبال چی می‌گردی؟'],
                    ['key' => 'answer', 'example' => 'آدم صادق و اهل گفتگو'],
                    ['key' => 'match_preview', 'example' => "Candidate #1 (user_id=12) [liked]\nReason: خونگرم\nSelf appearance tags: (none)\nSelf soft tags: اهل گفتگو (id=18, Personality)"],
                    ['key' => 'catalog', 'example' => [['id' => 18, 'name' => 'اهل گفتگو', 'type' => 'Personality']]],
                    ['key' => 'target_per_type', 'example' => 3],
                    ['key' => 'max_per_type', 'example' => 5],
                ],
                self::SYSTEM_PROMPT_PROFILE_TEXT_SELF_ANALYSIS => [
                    ['key' => 'locale', 'example' => 'fa'],
                    ['key' => 'display_name', 'example' => 'سارا'],
                    ['key' => 'gender', 'example' => 'Female'],
                    ['key' => 'language_rule', 'example' => 'Always write in warm conversational Persian.'],
                    ['key' => 'photo_summary', 'example' => 'Smiling outdoors, casual style'],
                    ['key' => 'collected_tags', 'example' => $collectedTagsExample],
                    ['key' => 'self_tags', 'example' => [['name' => 'اجتماعی', 'type' => 'Personality']]],
                    ['key' => 'self_tags_list', 'example' => 'اجتماعی، اهل سفر'],
                ],
                self::SYSTEM_PROMPT_PROFILE_TEXT_DESIRED_ANALYSIS => [
                    ['key' => 'locale', 'example' => 'fa'],
                    ['key' => 'display_name', 'example' => 'سارا'],
                    ['key' => 'gender', 'example' => 'Female'],
                    ['key' => 'language_rule', 'example' => 'Always write in warm conversational Persian.'],
                    ['key' => 'photo_summary', 'example' => 'Smiling outdoors, casual style'],
                    ['key' => 'collected_tags', 'example' => $collectedTagsExample],
                    ['key' => 'desired_tags', 'example' => [['name' => 'ورزشکار', 'type' => 'Lifestyle']]],
                    ['key' => 'desired_tags_list', 'example' => 'ورزشکار، اهل گفتگو'],
                ],
            ],
            'step_copy' => [
                ['key' => 'name', 'example' => 'سارا'],
                ['key' => 'estimate', 'example' => 250],
            ],
        ];
    }

}
