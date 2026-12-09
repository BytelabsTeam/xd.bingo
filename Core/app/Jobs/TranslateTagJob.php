<?php

namespace App\Jobs;

use App\Contracts\Ai\AiRegistrationProviderInterface;
use App\Models\Tag;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Fills `tags.translations` for the non-canonical app locales. Tags are always
 * stored canonically in Persian; this job translates the label at runtime so the
 * UI can show tags in other languages if/when they are surfaced publicly.
 */
class TranslateTagJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @return list<int> */
    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function __construct(public int $tagId) {}

    public function handle(AiRegistrationProviderInterface $ai): void
    {
        $tag = Tag::query()->find($this->tagId);
        if ($tag === null) {
            return;
        }

        $targetLocales = $this->targetLocales();
        if ($targetLocales === []) {
            return;
        }

        // Skip locales already translated (idempotent re-runs).
        $existing = is_array($tag->translations) ? $tag->translations : [];
        $missing = array_values(array_diff($targetLocales, array_keys($existing)));
        if ($missing === []) {
            return;
        }

        try {
            $translations = $ai->translateTag($tag->name, $tag->type, $missing);
        } catch (Throwable $e) {
            Log::warning('tag.translate.failed', [
                'tag_id' => $tag->id,
                'attempt' => $this->attempts(),
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        if ($translations === []) {
            return;
        }

        $tag->update(['translations' => array_merge($existing, $translations)]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::warning('tag.translate.gave_up', [
            'tag_id' => $this->tagId,
            'error' => $exception?->getMessage(),
        ]);
    }

    /** @return list<string> */
    private function targetLocales(): array
    {
        $canonical = (string) config('nahsenas.canonical_tag_locale', 'fa');
        $locales = (array) config('nahsenas.locales', ['fa', 'en']);

        return array_values(array_filter(
            array_map(static fn ($locale): string => (string) $locale, $locales),
            static fn (string $locale): bool => $locale !== '' && $locale !== $canonical,
        ));
    }
}
