<?php

namespace App\Services\Admin;

use App\Http\Resources\AdminQuizBattleCategoryResource;
use App\Http\Resources\AdminQuizBattleFeedbackResource;
use App\Http\Resources\AdminQuizBattleQuestionResource;
use App\Models\QuizBattleCategory;
use App\Models\QuizBattleQuestion;
use App\Models\QuizBattleQuestionFeedback;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class AdminQuizBattleService
{
    public function listCategories(): AnonymousResourceCollection
    {
        return AdminQuizBattleCategoryResource::collection(
            QuizBattleCategory::query()->withCount('questions')->orderBy('sort_order')->orderBy('id')->get(),
        );
    }

    /** @param  array<string, mixed>  $data */
    public function createCategory(array $data): AdminQuizBattleCategoryResource
    {
        $slug = $data['slug'] ?? Str::slug($data['title_fa'], '-');
        $category = QuizBattleCategory::query()->create([
            'slug' => $slug,
            'title_fa' => $data['title_fa'],
            'sort_order' => $data['sort_order'] ?? 0,
            'is_active' => $data['is_active'] ?? true,
        ]);

        return new AdminQuizBattleCategoryResource($category->loadCount('questions'));
    }

    /** @param  array<string, mixed>  $data */
    public function updateCategory(QuizBattleCategory $category, array $data): AdminQuizBattleCategoryResource
    {
        $category->update(array_filter([
            'slug' => $data['slug'] ?? null,
            'title_fa' => $data['title_fa'] ?? null,
            'sort_order' => $data['sort_order'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v) => $v !== null));

        return new AdminQuizBattleCategoryResource($category->fresh()->loadCount('questions'));
    }

    public function listQuestions(?int $categoryId = null, ?string $search = null): AnonymousResourceCollection
    {
        $query = QuizBattleQuestion::query()->with('category')->orderByDesc('id');

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($search !== null && $search !== '') {
            $query->where('prompt_fa', 'like', "%{$search}%");
        }

        return AdminQuizBattleQuestionResource::collection($query->paginate(30));
    }

    /** @param  array<string, mixed>  $data */
    public function createQuestion(array $data): AdminQuizBattleQuestionResource
    {
        $question = QuizBattleQuestion::query()->create([
            'category_id' => $data['category_id'],
            'prompt_fa' => $data['prompt_fa'],
            'options' => $data['options'],
            'correct_option_key' => $data['correct_option_key'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return new AdminQuizBattleQuestionResource($question->load('category'));
    }

    /** @param  array<string, mixed>  $data */
    public function updateQuestion(QuizBattleQuestion $question, array $data): AdminQuizBattleQuestionResource
    {
        $question->update(array_filter([
            'category_id' => $data['category_id'] ?? null,
            'prompt_fa' => $data['prompt_fa'] ?? null,
            'options' => $data['options'] ?? null,
            'correct_option_key' => $data['correct_option_key'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v) => $v !== null));

        return new AdminQuizBattleQuestionResource($question->fresh('category'));
    }

    public function deleteQuestion(QuizBattleQuestion $question): void
    {
        $question->delete();
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return array{imported: int, skipped: int}
     */
    public function importQuestions(array $rows): array
    {
        $imported = 0;
        $skipped = 0;

        DB::transaction(function () use ($rows, &$imported, &$skipped): void {
            foreach ($rows as $row) {
                $slug = trim((string) ($row['category_slug'] ?? ''));
                $category = QuizBattleCategory::query()->where('slug', $slug)->first();
                if ($category === null) {
                    $skipped++;

                    continue;
                }

                $prompt = trim((string) ($row['prompt_fa'] ?? ''));
                $options = $row['options'] ?? null;
                $correct = trim((string) ($row['correct_option_key'] ?? ''));
                if ($prompt === '' || ! is_array($options) || $correct === '') {
                    $skipped++;

                    continue;
                }

                QuizBattleQuestion::query()->updateOrCreate(
                    ['category_id' => $category->id, 'prompt_fa' => $prompt],
                    [
                        'options' => $options,
                        'correct_option_key' => $correct,
                        'is_active' => (bool) ($row['is_active'] ?? true),
                    ],
                );
                $imported++;
            }
        });

        return ['imported' => $imported, 'skipped' => $skipped];
    }

    public function feedbackSummary(?int $questionId = null): AnonymousResourceCollection
    {
        $query = QuizBattleQuestionFeedback::query()
            ->selectRaw('question_id, vote, COUNT(*) as votes_count')
            ->groupBy('question_id', 'vote')
            ->orderByDesc('votes_count');

        if ($questionId !== null) {
            $query->where('question_id', $questionId);
        }

        $rows = $query->with('question.category')->limit(200)->get();

        return AdminQuizBattleFeedbackResource::collection($rows);
    }
}
