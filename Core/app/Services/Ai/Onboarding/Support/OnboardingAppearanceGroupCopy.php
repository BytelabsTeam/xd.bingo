<?php

namespace App\Services\Ai\Onboarding\Support;

/**
 * Friendly per-group ask copy for the deterministic Self Appearance step.
 * Step-level `prompts.groups.{slug}.ask` overrides these defaults.
 */
final class OnboardingAppearanceGroupCopy
{
    public const STEP_KEY = 'self_appearance';

    /**
     * @return array{fa: string, en: string}
     */
    public static function askForGroup(string $slug): array
    {
        return self::defaultAsks()[$slug] ?? [
            'fa' => 'کدام گزینه بیشتر بهت می‌خوره؟',
            'en' => 'Which option fits you best?',
        ];
    }

    /**
     * Resolve ask copy for a group, preferring step prompt overrides.
     *
     * @param  array<string, mixed>|null  $step
     */
    public static function resolveAsk(?array $step, string $slug, string $locale): string
    {
        $preferEn = str_starts_with(strtolower($locale), 'en');
        $groups = is_array($step['prompts']['groups'] ?? null) ? $step['prompts']['groups'] : [];
        $override = is_array($groups[$slug]['ask'] ?? null) ? $groups[$slug]['ask'] : null;

        if (is_array($override)) {
            $fa = trim((string) ($override['fa'] ?? ''));
            $en = trim((string) ($override['en'] ?? ''));
            $picked = $preferEn ? ($en !== '' ? $en : $fa) : ($fa !== '' ? $fa : $en);
            if ($picked !== '') {
                return $picked;
            }
        }

        $defaults = self::askForGroup($slug);

        return $preferEn
            ? ($defaults['en'] !== '' ? $defaults['en'] : $defaults['fa'])
            : ($defaults['fa'] !== '' ? $defaults['fa'] : $defaults['en']);
    }

    /**
     * @return array{fa: string, en: string}
     */
    public static function intro(): array
    {
        return [
            'fa' => 'حالا یه کم درباره ظاهرت بگو — فقط از گزینه‌ها انتخاب کن ✨',
            'en' => 'Now tell me a bit about how you look — just pick from the options ✨',
        ];
    }

    /**
     * @return array{fa: string, en: string}
     */
    public static function invalidSelection(): array
    {
        return [
            'fa' => 'لطفاً از گزینه‌های همین سوال انتخاب کن.',
            'en' => 'Please pick from the options for this question.',
        ];
    }

    /**
     * @return array{fa: string, en: string}
     */
    public static function wrapUp(): array
    {
        return [
            'fa' => 'عالیه، ظاهرت رو ثبت کردم 👌',
            'en' => 'Great — your look is saved 👌',
        ];
    }

    /**
     * Default prompts.groups payload for seeding / admin reset.
     *
     * @return array<string, array{ask: array{fa: string, en: string}}>
     */
    public static function defaultGroupPrompts(): array
    {
        $out = [];
        foreach (self::defaultAsks() as $slug => $ask) {
            $out[$slug] = ['ask' => $ask];
        }

        return $out;
    }

    /**
     * @return array<string, array{fa: string, en: string}>
     */
    private static function defaultAsks(): array
    {
        return [
            'height' => [
                'fa' => 'قدت تقریباً چطوریه؟',
                'en' => 'How tall are you roughly?',
            ],
            'body_type' => [
                'fa' => 'هیکلت بیشتر شبیه کدومه؟',
                'en' => 'Which body type fits you best?',
            ],
            'skin_tone' => [
                'fa' => 'رنگ پوستت چه جوریه؟',
                'en' => 'What is your skin tone?',
            ],
            'eye_color' => [
                'fa' => 'رنگ چشمت چیه؟',
                'en' => 'What color are your eyes?',
            ],
            'hair' => [
                'fa' => 'موهات چه حالتی داره؟',
                'en' => 'How would you describe your hair?',
            ],
            'beard' => [
                'fa' => 'وضعیت ریش و صورتت چطوره؟',
                'en' => 'How about your facial hair?',
            ],
            'makeup' => [
                'fa' => 'معمولاً آرایش می‌کنی؟',
                'en' => 'Do you usually wear makeup?',
            ],
            'style' => [
                'fa' => 'استایلت بیشتر کدومه؟ (می‌تونی تا ۳ تا انتخاب کنی)',
                'en' => 'Which styles fit you? (pick up to 3)',
            ],
            'tattoo' => [
                'fa' => 'تاتو داری؟',
                'en' => 'Do you have tattoos?',
            ],
            'piercing' => [
                'fa' => 'پیرسینگ داری؟',
                'en' => 'Do you have piercings?',
            ],
        ];
    }
}
