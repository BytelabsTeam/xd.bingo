<?php

namespace Tests\Feature\Admin;

use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use Database\Seeders\TruthOrDareCategoriesSeeder;
use Tests\Feature\Admin\AdminTestCase;

class AdminTruthOrDareTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TruthOrDareCategoriesSeeder::class);
    }

    public function test_admin_can_create_and_import_questions(): void
    {
        $this->actingAsAdmin();

        $category = TruthOrDareQuestionCategory::query()->firstOrFail();

        $this->postJson('/api/admin/truth-or-dare/questions', [
            'category_id' => $category->id,
            'content_en' => 'Admin question?',
            'content_fa' => 'سوال ادمین؟',
        ])->assertCreated();

        $this->postJson('/api/admin/truth-or-dare/questions/import', [
            'rows' => [
                [
                    'category_code' => $category->code->value,
                    'content_en' => 'Imported?',
                    'content_fa' => 'وارد شده؟',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.imported', 1);

        $this->assertSame(2, TruthOrDareQuestion::query()->count());
    }

    public function test_import_skips_invalid_rows(): void
    {
        $this->actingAsAdmin();

        $category = TruthOrDareQuestionCategory::query()->firstOrFail();

        $this->postJson('/api/admin/truth-or-dare/questions/import', [
            'rows' => [
                [
                    'category_code' => 'not_a_real_category',
                    'content_en' => 'Bad row',
                    'content_fa' => 'ردیف بد',
                ],
                [
                    'category_code' => $category->code->value,
                    'content_en' => 'Good row?',
                    'content_fa' => 'ردیف خوب؟',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.imported', 1)
            ->assertJsonPath('data.skipped', 1);

        $this->assertSame(1, TruthOrDareQuestion::query()->count());
    }

    public function test_create_question_requires_both_languages(): void
    {
        $this->actingAsAdmin();

        $category = TruthOrDareQuestionCategory::query()->firstOrFail();

        $this->postJson('/api/admin/truth-or-dare/questions', [
            'category_id' => $category->id,
            'content_en' => 'Only English?',
        ])->assertUnprocessable();
    }

    public function test_admin_can_update_category_active_flag(): void
    {
        $this->actingAsAdmin();

        $category = TruthOrDareQuestionCategory::query()->firstOrFail();

        $this->putJson("/api/admin/truth-or-dare/categories/{$category->id}", [
            'is_active' => false,
        ])->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('truth_or_dare_question_categories', [
            'id' => $category->id,
            'is_active' => false,
        ]);
    }
}
