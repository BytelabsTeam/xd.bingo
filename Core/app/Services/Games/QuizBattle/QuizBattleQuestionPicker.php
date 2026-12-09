<?php

namespace App\Services\Games\QuizBattle;

use App\Exceptions\BusinessRuleException;
use App\Models\QuizBattleCategory;
use App\Models\QuizBattleQuestion;
use App\Support\ApiErrorCode;
use Illuminate\Support\Collection;

class QuizBattleQuestionPicker
{
    public const QUESTIONS_PER_ROUND = 3;

    public const CATEGORY_OFFERS = 3;

    /**
     * @param  list<int>  $usedCategoryIds
     * @param  list<int>  $excludeOfferIds
     * @return list<array{id: int, slug: string, title_fa: string}>
     */
    public function offerCategories(array $usedCategoryIds, array $excludeOfferIds = []): array
    {
        $query = QuizBattleCategory::query()
            ->where('is_active', true)
            ->whereHas('questions', fn ($q) => $q->where('is_active', true))
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($usedCategoryIds !== []) {
            $query->whereNotIn('id', $usedCategoryIds);
        }

        /** @var Collection<int, QuizBattleCategory> $available */
        $available = $query->get();

        if ($excludeOfferIds !== []) {
            $filtered = $available->whereNotIn('id', $excludeOfferIds)->values();
            if ($filtered->count() >= self::CATEGORY_OFFERS) {
                $available = $filtered;
            }
        }

        if ($available->count() < self::CATEGORY_OFFERS) {
            throw new BusinessRuleException(
                'Not enough quiz categories available.',
                ApiErrorCode::GameNoQuestions,
            );
        }

        return $available
            ->shuffle()
            ->take(self::CATEGORY_OFFERS)
            ->map(fn (QuizBattleCategory $category): array => [
                'id' => $category->id,
                'slug' => $category->slug,
                'title_fa' => $category->title_fa,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{
     *   id: int,
     *   prompt_fa: string,
     *   options: array<string, string>,
     *   correct_option_key: string
     * }>
     */
    public function pickQuestions(int $categoryId): array
    {
        $questions = QuizBattleQuestion::query()
            ->where('category_id', $categoryId)
            ->where('is_active', true)
            ->inRandomOrder()
            ->limit(self::QUESTIONS_PER_ROUND)
            ->get();

        if ($questions->count() < self::QUESTIONS_PER_ROUND) {
            throw new BusinessRuleException(
                'Not enough questions in this category.',
                ApiErrorCode::GameNoQuestions,
            );
        }

        return $questions->map(function (QuizBattleQuestion $question): array {
            $options = $question->options;
            if (! is_array($options) || count($options) < 4) {
                throw new BusinessRuleException(
                    'Question options are invalid.',
                    ApiErrorCode::GameNoQuestions,
                );
            }

            return [
                'id' => $question->id,
                'prompt_fa' => $question->prompt_fa,
                'options' => $options,
                'correct_option_key' => $question->correct_option_key,
            ];
        })->all();
    }
}
