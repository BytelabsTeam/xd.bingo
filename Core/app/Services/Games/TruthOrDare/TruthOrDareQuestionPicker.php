<?php

namespace App\Services\Games\TruthOrDare;

use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareCategoryCode;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Facades\Cache;

class TruthOrDareQuestionPicker
{
    private const CACHE_KEY_PREFIX = 'tod:asked:';

    public function __construct(
        private readonly ProductSettingsService $settings,
    ) {}

    public function pick(int $chatSessionId, TruthOrDareCategoryCode $categoryCode): ?TruthOrDareQuestion
    {
        $category = TruthOrDareQuestionCategory::query()
            ->where('code', $categoryCode)
            ->where('is_active', true)
            ->first();

        if ($category === null) {
            return null;
        }

        $askedIds = $this->getAskedIds($chatSessionId);
        $pool = TruthOrDareQuestion::query()
            ->where('category_id', $category->id)
            ->where('is_active', true)
            ->when($askedIds !== [], fn ($q) => $q->whereNotIn('id', $askedIds))
            ->get();

        if ($pool->isEmpty()) {
            $this->clearCategoryAsked($chatSessionId, $category->id);
            $pool = TruthOrDareQuestion::query()
                ->where('category_id', $category->id)
                ->where('is_active', true)
                ->get();
        }

        if ($pool->isEmpty()) {
            return null;
        }

        return $pool->random();
    }

    public function markAnswered(int $chatSessionId, int $questionId): void
    {
        $key = $this->key($chatSessionId);
        $asked = $this->getAskedIds($chatSessionId);
        if (! in_array($questionId, $asked, true)) {
            $asked[] = $questionId;
        }

        $ttlDays = $this->settings->getInt(ProductSettingKey::TruthOrDareAskedQuestionsTtlDays, 7);
        Cache::put($key, $asked, now()->addDays(max(1, $ttlDays)));
    }

    /** @return list<int> */
    private function getAskedIds(int $chatSessionId): array
    {
        $value = Cache::get($this->key($chatSessionId), []);

        return is_array($value) ? array_map('intval', $value) : [];
    }

    private function clearCategoryAsked(int $chatSessionId, int $categoryId): void
    {
        $categoryQuestionIds = TruthOrDareQuestion::query()
            ->where('category_id', $categoryId)
            ->pluck('id')
            ->all();

        if ($categoryQuestionIds === []) {
            return;
        }

        $key = $this->key($chatSessionId);
        $asked = array_values(array_diff($this->getAskedIds($chatSessionId), $categoryQuestionIds));
        $ttlDays = $this->settings->getInt(ProductSettingKey::TruthOrDareAskedQuestionsTtlDays, 7);
        Cache::put($key, $asked, now()->addDays(max(1, $ttlDays)));
    }

    private function key(int $chatSessionId): string
    {
        return self::CACHE_KEY_PREFIX.$chatSessionId;
    }
}
