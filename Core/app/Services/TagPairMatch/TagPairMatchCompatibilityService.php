<?php

namespace App\Services\TagPairMatch;

use App\Enums\ProductSettingKey;
use App\Exceptions\BusinessRuleException;
use App\Models\Tag;
use App\Models\TagPairMatchRun;
use App\Models\User;
use App\Services\Ai\Onboarding\Support\OnboardingSystemPromptResolver;
use App\Services\Settings\ProductSettingsService;
use App\Services\Tags\TagAssignmentService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TagPairMatchCompatibilityService
{
    public function __construct(
        private readonly TagAssignmentService $tagAssignments,
        private readonly ProductSettingsService $settings,
        private readonly OnboardingSystemPromptResolver $promptResolver,
    ) {}

    public static function defaultPromptTemplate(): string
    {
        return <<<'PROMPT'
You write one warm, specific paragraph for a mutual-match reveal screen in a dating/friendship app. {{language_rule}}

The reader's display name is {{seeker_name}}. The matched person's display name is {{matched_name}}.
You may address the reader as "you" and/or by {{seeker_name}}, and refer to the match as {{matched_name}}.

Explain two things in one flowing paragraph (3–5 sentences):
1) why {{matched_name}} fits what {{seeker_name}} is looking for,
2) why {{matched_name}} would likely like {{seeker_name}} back.

Be concrete: ground the copy in the mutual-fit traits and profile blurbs below. Sound like a sharp friend, not a horoscope, résumé, or admin note. No title, bullets, quotes, emojis, or lecture about the numeric score.

Mutual fit for you (traits you want that they have): {{why_you_like_them}}
Mutual fit for them (traits they want that you have): {{why_they_like_you}}
Your self tags: {{seeker_self}}
Your desired tags: {{seeker_desired}}
Their self tags: {{matched_self}}
Their desired tags: {{matched_desired}}
Your profile blurb: {{seeker_self_text}}
What you want: {{seeker_desired_text}}
Their profile blurb: {{matched_self_text}}
What they want: {{matched_desired_text}}
Approx. match score (optional context only): {{score}}
PROMPT;
    }

    /**
     * Generate (or return cached) one-paragraph why-this-match copy for the seeker.
     */
    public function forRun(User $viewer, TagPairMatchRun $run, string $locale = 'fa'): string
    {
        if ((int) $run->seeker_id !== (int) $viewer->id) {
            throw new BusinessRuleException(
                'Tag pair match run not found.',
                ApiErrorCode::TagPairMatchRunNotFound,
            );
        }

        $cached = trim((string) ($run->compatibility_text ?? ''));
        if ($cached !== '') {
            return $cached;
        }

        $run->loadMissing(['seeker', 'matchedUser']);
        $seeker = $run->seeker;
        $matched = $run->matchedUser;

        if ($seeker === null || $matched === null) {
            throw new BusinessRuleException(
                'Tag pair match run not found.',
                ApiErrorCode::TagPairMatchRunNotFound,
            );
        }

        $locale = strtolower(substr($locale, 0, 2)) ?: 'fa';
        $context = $this->buildContext($seeker, $matched, (int) $run->score, $locale);
        $text = $this->generateWithOpenAi($context, $locale) ?? $this->fallbackText($context, $locale);

        $run->forceFill(['compatibility_text' => $text])->save();

        return $text;
    }

    /**
     * @return array{
     *     score: int,
     *     seeker_name: string,
     *     matched_name: string,
     *     seeker_self: list<string>,
     *     seeker_desired: list<string>,
     *     matched_self: list<string>,
     *     matched_desired: list<string>,
     *     why_you_like_them: list<string>,
     *     why_they_like_you: list<string>,
     *     seeker_self_text: string,
     *     seeker_desired_text: string,
     *     matched_self_text: string,
     *     matched_desired_text: string
     * }
     */
    private function buildContext(User $seeker, User $matched, int $score, string $locale): array
    {
        $tagsByUser = $this->tagAssignments->tagIdsByUserIds([$seeker->id, $matched->id]);
        $seekerTags = $tagsByUser[$seeker->id] ?? ['self' => [], 'desired' => []];
        $matchedTags = $tagsByUser[$matched->id] ?? ['self' => [], 'desired' => []];

        $allIds = array_values(array_unique(array_merge(
            $seekerTags['self'],
            $seekerTags['desired'],
            $matchedTags['self'],
            $matchedTags['desired'],
        )));

        $labels = $this->labelMap($allIds, $locale);

        $seekerSelf = $this->labelsFor($seekerTags['self'], $labels);
        $seekerDesired = $this->labelsFor($seekerTags['desired'], $labels);
        $matchedSelf = $this->labelsFor($matchedTags['self'], $labels);
        $matchedDesired = $this->labelsFor($matchedTags['desired'], $labels);

        $whyYou = $this->labelsFor(
            array_values(array_intersect($seekerTags['desired'], $matchedTags['self'])),
            $labels,
        );
        $whyThem = $this->labelsFor(
            array_values(array_intersect($matchedTags['desired'], $seekerTags['self'])),
            $labels,
        );

        return [
            'score' => $score,
            'seeker_name' => $seeker->display_name ?: 'You',
            'matched_name' => $matched->display_name ?: 'Them',
            'seeker_self' => $seekerSelf,
            'seeker_desired' => $seekerDesired,
            'matched_self' => $matchedSelf,
            'matched_desired' => $matchedDesired,
            'why_you_like_them' => $whyYou,
            'why_they_like_you' => $whyThem,
            'seeker_self_text' => trim((string) ($seeker->self_text ?? '')),
            'seeker_desired_text' => trim((string) ($seeker->desired_text ?? '')),
            'matched_self_text' => trim((string) ($matched->self_text ?? '')),
            'matched_desired_text' => trim((string) ($matched->desired_text ?? '')),
        ];
    }

    /**
     * @param  array{
     *     score: int,
     *     seeker_name: string,
     *     matched_name: string,
     *     seeker_self: list<string>,
     *     seeker_desired: list<string>,
     *     matched_self: list<string>,
     *     matched_desired: list<string>,
     *     why_you_like_them: list<string>,
     *     why_they_like_you: list<string>,
     *     seeker_self_text: string,
     *     seeker_desired_text: string,
     *     matched_self_text: string,
     *     matched_desired_text: string
     * }  $context
     */
    private function generateWithOpenAi(array $context, string $locale): ?string
    {
        $token = (string) $this->settings->get(ProductSettingKey::OpenAiApiToken, '');
        if ($token === '') {
            return null;
        }

        $baseUrl = (string) $this->settings->get(ProductSettingKey::OpenAiBaseUrl, 'https://api.openai.com/v1');
        $model = (string) $this->settings->get(ProductSettingKey::OpenAiModel, 'gpt-4o-mini');
        $persian = str_starts_with(strtolower($locale), 'fa');

        $template = trim((string) $this->settings->get(
            ProductSettingKey::AiSystemPromptTagPairMatchCompatibility,
            '',
        ));
        if ($template === '') {
            $template = self::defaultPromptTemplate();
        }

        $systemPrompt = $this->promptResolver->render($template, [
            'language_rule' => $persian
                ? 'Respond in natural conversational Persian (Farsi).'
                : 'Respond in natural conversational English.',
            'matched_name' => $context['matched_name'],
            'seeker_name' => $context['seeker_name'],
            'score' => (string) $context['score'],
            'why_you_like_them' => $this->joinLabels($context['why_you_like_them'], $persian),
            'why_they_like_you' => $this->joinLabels($context['why_they_like_you'], $persian),
            'seeker_self' => $this->joinLabels($context['seeker_self'], $persian),
            'seeker_desired' => $this->joinLabels($context['seeker_desired'], $persian),
            'matched_self' => $this->joinLabels($context['matched_self'], $persian),
            'matched_desired' => $this->joinLabels($context['matched_desired'], $persian),
            'seeker_self_text' => $context['seeker_self_text'] !== '' ? $context['seeker_self_text'] : '—',
            'seeker_desired_text' => $context['seeker_desired_text'] !== '' ? $context['seeker_desired_text'] : '—',
            'matched_self_text' => $context['matched_self_text'] !== '' ? $context['matched_self_text'] : '—',
            'matched_desired_text' => $context['matched_desired_text'] !== '' ? $context['matched_desired_text'] : '—',
        ]);

        try {
            $response = Http::withToken($token)
                ->timeout(45)
                ->post(rtrim($baseUrl, '/').'/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        [
                            'role' => 'user',
                            'content' => $persian
                                ? 'فقط همان یک پاراگراف را بنویس. بدون عنوان، بدون لیست، بدون نقل‌قول.'
                                : 'Write only that single paragraph. No title, list, or quotes.',
                        ],
                    ],
                    'temperature' => 0.7,
                    'max_tokens' => 320,
                ])
                ->throw()
                ->json();

            $text = trim((string) ($response['choices'][0]['message']['content'] ?? ''));
            $text = trim($text, " \t\n\r\0\x0B\"'«»");

            return $text !== '' ? $text : null;
        } catch (\Throwable $e) {
            Log::warning('tag_pair_match.compatibility_failed', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @param  array{
     *     score: int,
     *     seeker_name: string,
     *     matched_name: string,
     *     seeker_self: list<string>,
     *     seeker_desired: list<string>,
     *     matched_self: list<string>,
     *     matched_desired: list<string>,
     *     why_you_like_them: list<string>,
     *     why_they_like_you: list<string>,
     *     seeker_self_text: string,
     *     seeker_desired_text: string,
     *     matched_self_text: string,
     *     matched_desired_text: string
     * }  $context
     */
    private function fallbackText(array $context, string $locale): string
    {
        $persian = str_starts_with(strtolower($locale), 'fa');
        $name = $context['matched_name'];
        $youLike = $this->joinLabels($context['why_you_like_them'], $persian);
        $theyLike = $this->joinLabels($context['why_they_like_you'], $persian);

        if ($persian) {
            $parts = ["{$name} به نظر می‌رسه برای تو گزینهٔ مناسبی باشه"];
            if ($youLike !== '—') {
                $parts[] = "چون دنبال آدمی با ویژگی‌هایی مثل {$youLike} هستی و این‌ها در او دیده می‌شه";
            }
            if ($theyLike !== '—') {
                $parts[] = "و از طرف دیگه، او هم دنبال کسی مثل تو با ویژگی‌هایی مثل {$theyLike} می‌گرده";
            }
            $parts[] = 'پس احتمال اینکه همدیگه رو دوست داشته باشید بالاست.';

            return implode('؛ ', $parts);
        }

        $parts = ["{$name} looks like a strong match for you"];
        if ($youLike !== '—') {
            $parts[] = "you want traits like {$youLike}, and they show them";
        }
        if ($theyLike !== '—') {
            $parts[] = "they are looking for someone like you with traits such as {$theyLike}";
        }
        $parts[] = 'so there is a real chance you would both enjoy each other.';

        return implode('; ', $parts);
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    private function labelMap(array $ids, string $locale): array
    {
        if ($ids === []) {
            return [];
        }

        $canonical = (string) config('nahsenas.canonical_tag_locale', 'fa');
        $short = strtolower(substr($locale, 0, 2));

        $map = [];
        foreach (Tag::query()->whereIn('id', $ids)->get(['id', 'name', 'translations']) as $tag) {
            $translations = is_array($tag->translations) ? $tag->translations : [];
            $label = $short === $canonical
                ? (string) $tag->name
                : (string) ($translations[$short] ?? $tag->name);
            $map[(int) $tag->id] = $label !== '' ? $label : (string) $tag->name;
        }

        return $map;
    }

    /**
     * @param  list<int>  $ids
     * @param  array<int, string>  $labels
     * @return list<string>
     */
    private function labelsFor(array $ids, array $labels): array
    {
        $out = [];
        foreach ($ids as $id) {
            $label = $labels[(int) $id] ?? null;
            if ($label !== null && $label !== '') {
                $out[] = $label;
            }
        }

        return array_values(array_unique($out));
    }

    /** @param  list<string>  $labels */
    private function joinLabels(array $labels, bool $persian): string
    {
        if ($labels === []) {
            return '—';
        }

        $slice = array_slice($labels, 0, 8);

        return $persian ? implode('، ', $slice) : implode(', ', $slice);
    }
}
