<?php

namespace App\Services\Ai;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\DTO\Ai\DesiredAppearanceExtractionResult;
use App\DTO\Ai\LocationResolutionResult;
use App\DTO\Ai\ProfileTextSynthesisResult;
use App\DTO\Ai\SoftTagsExtractionResult;
use App\Enums\TagType;
use Illuminate\Support\Facades\Log;

class LogAiRegistrationProvider implements AiRegistrationProviderInterface
{
    /** @var array<string, array{self: array{fa: string, en: string}, desired: array{fa: string, en: string}}> */
    private const MOCK_TAGS = [
        'Appearance' => [
            'self' => ['fa' => 'استایل اسپرت', 'en' => 'sporty look'],
            'desired' => ['fa' => 'استایل اسپرت', 'en' => 'sporty look'],
        ],
        'Personality' => [
            'self' => ['fa' => 'برون‌گرا', 'en' => 'outgoing'],
            'desired' => ['fa' => 'اهل گفتگو', 'en' => 'conversational partner'],
        ],
        'Habits' => [
            'self' => ['fa' => 'اهل ورزش', 'en' => 'fitness habit'],
            'desired' => ['fa' => 'منظم در روتین', 'en' => 'routine-driven partner'],
        ],
        'Lifestyle' => [
            'self' => ['fa' => 'فعال', 'en' => 'active lifestyle'],
            'desired' => ['fa' => 'اهل ماجراجویی', 'en' => 'adventurous partner'],
        ],
        'Interests' => [
            'self' => ['fa' => 'موسیقی', 'en' => 'music interest'],
            'desired' => ['fa' => 'اهل کتاب', 'en' => 'reader partner'],
        ],
        'Values' => [
            'self' => ['fa' => 'صادق', 'en' => 'honest'],
            'desired' => ['fa' => 'صداقت در رابطه', 'en' => 'honesty in relationship'],
        ],
    ];

    public function resolveLocation(array $messages, array $context = []): LocationResolutionResult
    {
        $lastUser = '';
        foreach (array_reverse($messages) as $message) {
            if (($message['role'] ?? '') === 'user') {
                $lastUser = (string) ($message['content'] ?? '');
                break;
            }
        }

        Log::info('ai.provider.resolve_location', ['provider' => 'log', 'user_message' => $lastUser]);

        if ($lastUser === '') {
            return new LocationResolutionResult(locationValid: false);
        }

        if (str_contains(mb_strtolower($lastUser), 'asdf')) {
            return new LocationResolutionResult(locationValid: false);
        }

        if (str_contains(mb_strtolower($lastUser), 'london')) {
            return new LocationResolutionResult(
                locationValid: true,
                location: [
                    'city_name' => 'London',
                    'province_name' => 'England',
                    'country_name' => 'United Kingdom',
                    'province_id' => 0,
                    'city_id' => 0,
                ],
            );
        }

        $location = [
            'city_name' => $lastUser,
            'province_name' => '',
            'country_name' => 'ایران',
            'province_id' => 0,
            'city_id' => 0,
        ];

        if (str_contains($lastUser, 'تهران') || str_contains(mb_strtolower($lastUser), 'tehran')) {
            $location['province_name'] = 'تهران';
            $location['country_name'] = 'ایران';
        } else {
            $location['province_name'] = $lastUser;
        }

        return new LocationResolutionResult(locationValid: true, location: $location);
    }

    public function synthesizeProfileSelfText(array $messages, array $context = []): ProfileTextSynthesisResult
    {
        $locale = (string) ($context['locale'] ?? 'fa');
        $name = (string) ($context['display_name'] ?? ($locale === 'fa' ? 'این عضو' : 'This member'));
        $tags = (string) ($context['self_tags_list'] ?? '');

        return new ProfileTextSynthesisResult(
            text: $locale === 'fa'
                ? "{$name} آدمی اجتماعی و خونگرمه".($tags !== '' ? " و با برچسب‌هایی مثل {$tags} توصیف می‌شود" : '').'. در گفتگو باز و صمیمی به‌نظر می‌رسد و از وقت گذراندن با آدم‌های نزدیکش لذت می‌برد.'
                : "{$name} comes across as warm and social".($tags !== '' ? ", with traits like {$tags}" : '').'. In conversation they feel open and enjoy spending time with people they click with.',
        );
    }

    public function synthesizeProfileDesiredText(array $messages, array $context = []): ProfileTextSynthesisResult
    {
        $locale = (string) ($context['locale'] ?? 'fa');
        $tags = (string) ($context['desired_tags_list'] ?? '');

        return new ProfileTextSynthesisResult(
            text: $locale === 'fa'
                ? 'به‌دنبال کسی است که ارتباطش واقعی و گفتگو محور باشد'.($tags !== '' ? " و ویژگی‌هایی مثل {$tags} برایش جذاب باشد" : '').'. ترجیح می‌دهد با آدمی کنار بیاید که انرژی‌اش با سبک زندگی‌اش جور باشد و احترام متقابل را جدی بگیرد.'
                : 'They want someone whose connection feels genuine and conversation-first'.($tags !== '' ? ", with qualities like {$tags}" : '').'. They prefer a partner whose energy fits their lifestyle and who takes mutual respect seriously.',
        );
    }

    public function extractSelfSoftTags(array $messages, array $context = []): SoftTagsExtractionResult
    {
        return new SoftTagsExtractionResult(tagIds: $this->mockCatalogIds($context['catalog'] ?? [], 3));
    }

    public function extractDesiredAppearanceTags(array $messages, array $context = []): DesiredAppearanceExtractionResult
    {
        $byGroup = [];
        $answer = mb_strtolower((string) ($context['answer'] ?? ''));
        $matchPreview = trim((string) ($context['match_preview'] ?? ''));
        if (($answer === '' || str_contains($answer, 'asdf')) && $matchPreview === '') {
            return new DesiredAppearanceExtractionResult;
        }

        foreach ($context['appearance_groups'] ?? [] as $group) {
            if (! is_array($group)) {
                continue;
            }
            $slug = (string) ($group['slug'] ?? '');
            $options = is_array($group['options'] ?? null) ? $group['options'] : [];
            $firstId = (int) ($options[0]['id'] ?? 0);
            if ($slug === '' || $firstId <= 0) {
                continue;
            }
            if (($group['selection_mode'] ?? 'single') === 'multi') {
                $byGroup[$slug] = [$firstId];
            } else {
                $byGroup[$slug] = $firstId;
            }
        }

        return new DesiredAppearanceExtractionResult(byGroup: $byGroup);
    }

    public function extractDesiredSoftTags(array $messages, array $context = []): SoftTagsExtractionResult
    {
        return new SoftTagsExtractionResult(tagIds: $this->mockCatalogIds($context['catalog'] ?? [], 3));
    }

    /**
     * @param  list<array{id?: int, type?: string}>  $catalog
     * @return list<int>
     */
    private function mockCatalogIds(array $catalog, int $perType): array
    {
        $ids = [];
        $perTypeCount = [];
        foreach ($catalog as $row) {
            if (! is_array($row)) {
                continue;
            }
            $id = (int) ($row['id'] ?? 0);
            $type = (string) ($row['type'] ?? '');
            if ($id <= 0 || $type === '' || in_array($id, $ids, true)) {
                continue;
            }
            $count = $perTypeCount[$type] ?? 0;
            if ($count >= $perType) {
                continue;
            }
            $perTypeCount[$type] = $count + 1;
            $ids[] = $id;
        }

        return $ids;
    }

    public function translateTag(string $name, TagType $type, array $targetLocales): array
    {
        // Deterministic mock: reuse the fa→en pairs we already keep for tags when we
        // recognise the label, otherwise echo the canonical name so the column fills.
        $faToEn = [];
        foreach (self::MOCK_TAGS as $pair) {
            $faToEn[$pair['self']['fa']] = $pair['self']['en'];
            $faToEn[$pair['desired']['fa']] = $pair['desired']['en'];
        }

        $translations = [];
        foreach ($targetLocales as $locale) {
            $translations[$locale] = $locale === 'en'
                ? ($faToEn[$name] ?? $name)
                : $name;
        }

        return $translations;
    }
}
