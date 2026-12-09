<?php

namespace App\Services\Admin;

use App\Enums\TruthOrDareCategoryCode;
use App\Http\Resources\AdminTruthOrDareQuestionResource;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class AdminTruthOrDareService
{
    public function listCategories(): AnonymousResourceCollection
    {
        return AdminTruthOrDareQuestionResource::collection(
            TruthOrDareQuestionCategory::query()->orderBy('sort_order')->get(),
        );
    }

    public function listQuestions(?int $categoryId = null, ?string $search = null): AnonymousResourceCollection
    {
        $query = TruthOrDareQuestion::query()->with('category')->orderByDesc('id');

        if ($categoryId !== null) {
            $query->where('category_id', $categoryId);
        }

        if ($search !== null && $search !== '') {
            $query->where(function ($q) use ($search): void {
                $q->where('content_en', 'like', "%{$search}%")
                    ->orWhere('content_fa', 'like', "%{$search}%");
            });
        }

        return AdminTruthOrDareQuestionResource::collection($query->paginate(30));
    }

    /** @param  array<string, mixed>  $data */
    public function createQuestion(array $data): AdminTruthOrDareQuestionResource
    {
        $question = TruthOrDareQuestion::query()->create([
            'category_id' => $data['category_id'],
            'content_en' => $data['content_en'],
            'content_fa' => $data['content_fa'],
            'is_active' => $data['is_active'] ?? true,
        ]);

        return new AdminTruthOrDareQuestionResource($question->load('category'));
    }

    /** @param  array<string, mixed>  $data */
    public function updateQuestion(TruthOrDareQuestion $question, array $data): AdminTruthOrDareQuestionResource
    {
        $question->update(array_filter([
            'category_id' => $data['category_id'] ?? null,
            'content_en' => $data['content_en'] ?? null,
            'content_fa' => $data['content_fa'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v) => $v !== null));

        return new AdminTruthOrDareQuestionResource($question->fresh('category'));
    }

    public function deleteQuestion(TruthOrDareQuestion $question): void
    {
        $question->delete();
    }

    /** @param  array<string, mixed>  $data */
    public function updateCategory(TruthOrDareQuestionCategory $category, array $data): AdminTruthOrDareQuestionResource
    {
        $category->update(array_filter([
            'name_en' => $data['name_en'] ?? null,
            'name_fa' => $data['name_fa'] ?? null,
            'sort_order' => $data['sort_order'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v) => $v !== null));

        return new AdminTruthOrDareQuestionResource($category->fresh());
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
                $code = TruthOrDareCategoryCode::tryFrom((string) ($row['category_code'] ?? ''));
                if ($code === null) {
                    $skipped++;

                    continue;
                }

                $category = TruthOrDareQuestionCategory::query()->where('code', $code)->first();
                if ($category === null) {
                    $skipped++;

                    continue;
                }

                $contentEn = trim((string) ($row['content_en'] ?? ''));
                $contentFa = trim((string) ($row['content_fa'] ?? ''));
                if ($contentEn === '' || $contentFa === '') {
                    $skipped++;

                    continue;
                }

                TruthOrDareQuestion::query()->updateOrCreate(
                    ['category_id' => $category->id, 'content_en' => $contentEn],
                    ['content_fa' => $contentFa, 'is_active' => true],
                );
                $imported++;
            }
        });

        return ['imported' => $imported, 'skipped' => $skipped];
    }
}
