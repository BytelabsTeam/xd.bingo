<?php

namespace App\Services\Ai\Onboarding\Support;

/**
 * Accept LLM by_group keyed by slug or Persian group name, with option ids or names.
 *
 * @phpstan-type AppearanceGroup array{slug?: string, name?: string, selection_mode?: string, max?: int, options?: list<array{id?: int, name?: string}>}
 */
final class OnboardingAppearanceByGroupNormalizer
{
    /**
     * @param  array<string, mixed>  $byGroup
     * @param  list<AppearanceGroup>  $groups
     * @return array<string, int|list<int>>
     */
    public static function normalize(array $byGroup, array $groups): array
    {
        $indexed = [];
        $aliases = [];

        foreach ($groups as $group) {
            if (! is_array($group)) {
                continue;
            }
            $slug = (string) ($group['slug'] ?? '');
            if ($slug === '') {
                continue;
            }

            $optionIds = [];
            $optionNames = [];
            foreach ($group['options'] ?? [] as $option) {
                if (! is_array($option)) {
                    continue;
                }
                $id = (int) ($option['id'] ?? 0);
                if ($id <= 0) {
                    continue;
                }
                $optionIds[$id] = true;
                $name = self::fold((string) ($option['name'] ?? ''));
                if ($name !== '') {
                    $optionNames[$name] = $id;
                }
            }

            $indexed[$slug] = [
                'mode' => (string) ($group['selection_mode'] ?? 'single'),
                'max' => max(1, (int) ($group['max'] ?? 1)),
                'options' => $optionIds,
                'names' => $optionNames,
            ];
            $aliases[self::fold($slug)] = $slug;
            $groupName = self::fold((string) ($group['name'] ?? ''));
            if ($groupName !== '') {
                $aliases[$groupName] = $slug;
            }
        }

        $out = [];
        foreach ($byGroup as $key => $value) {
            $slug = $aliases[self::fold((string) $key)] ?? null;
            if ($slug === null || ! isset($indexed[$slug]) || $value === null || $value === '') {
                continue;
            }

            $meta = $indexed[$slug];
            $rawValues = is_array($value) ? $value : [$value];
            $ids = [];
            foreach ($rawValues as $raw) {
                $id = self::resolveOptionId($raw, $meta);
                if ($id <= 0 || ! isset($meta['options'][$id]) || in_array($id, $ids, true)) {
                    continue;
                }
                $ids[] = $id;
            }

            if ($ids === []) {
                continue;
            }

            if ($meta['mode'] !== 'multi') {
                $out[$slug] = $ids[0];

                continue;
            }

            $out[$slug] = array_slice($ids, 0, $meta['max']);
        }

        return $out;
    }

    /**
     * @param  array{options: array<int, true>, names: array<string, int>}  $meta
     */
    private static function resolveOptionId(mixed $raw, array $meta): int
    {
        if (is_int($raw) || (is_string($raw) && is_numeric($raw))) {
            return (int) $raw;
        }

        $name = self::fold((string) $raw);

        return $name !== '' ? ($meta['names'][$name] ?? 0) : 0;
    }

    private static function fold(string $value): string
    {
        $value = trim(mb_strtolower($value));
        $value = str_replace(['‌', 'ـ', 'ي', 'ك'], ['', '', 'ی', 'ک'], $value);

        return preg_replace('/\s+/u', ' ', $value) ?? $value;
    }
}
