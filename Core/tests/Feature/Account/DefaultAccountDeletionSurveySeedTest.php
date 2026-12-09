<?php

namespace Tests\Feature\Account;

use App\Enums\AccountDeletionQuestionType;
use App\Models\AccountDeletionQuestion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DefaultAccountDeletionSurveySeedTest extends TestCase
{
    use RefreshDatabase;

    public function test_migration_seeds_four_default_questions(): void
    {
        $questions = AccountDeletionQuestion::query()
            ->with('options')
            ->orderBy('sort_order')
            ->get();

        $this->assertCount(4, $questions);
        $this->assertSame(AccountDeletionQuestionType::SingleChoice, $questions[0]->type);
        $this->assertSame(AccountDeletionQuestionType::MultiChoice, $questions[1]->type);
        $this->assertSame(AccountDeletionQuestionType::Scale, $questions[2]->type);
        $this->assertSame(AccountDeletionQuestionType::FreeText, $questions[3]->type);
        $this->assertGreaterThanOrEqual(2, $questions[0]->options->count());
        $this->assertGreaterThanOrEqual(2, $questions[1]->options->count());
        $this->assertSame(1, $questions[2]->scale_min);
        $this->assertSame(5, $questions[2]->scale_max);
    }
}
