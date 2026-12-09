<?php

namespace Tests\Unit\Services\Account;

use App\Enums\AccountDeletionQuestionType;
use App\Enums\AccountStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\AccountDeletionAnswer;
use App\Models\AccountDeletionEvent;
use App\Models\AccountDeletionQuestion;
use App\Models\AccountDeletionQuestionOption;
use App\Models\User;
use App\Services\Account\AccountDeletionSurveyService;
use App\Support\AccountDeletionConfirmation;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccountDeletionSurveyServiceTest extends TestCase
{
    use RefreshDatabase;

    private AccountDeletionSurveyService $survey;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('account_deletion_question_options')->delete();
        DB::table('account_deletion_questions')->delete();
        $this->survey = app(AccountDeletionSurveyService::class);
    }

    public function test_validate_normalizes_choice_and_keeps_snapshot_labels(): void
    {
        $question = AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'چرا حذف می‌کنید؟',
            'type' => AccountDeletionQuestionType::SingleChoice,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $option = AccountDeletionQuestionOption::query()->create([
            'question_id' => $question->id,
            'label_fa' => 'ناامن',
            'sort_order' => 0,
            'is_active' => true,
        ]);

        $normalized = $this->survey->validateAndNormalizeAnswers(
            $this->survey->activeQuestions(),
            [['question_id' => $question->id, 'option_ids' => [$option->id]]],
        );

        $this->assertCount(1, $normalized);
        $this->assertSame('چرا حذف می‌کنید؟', $normalized[0]['prompt_fa_snapshot']);
        $this->assertSame(['ناامن'], $normalized[0]['selected_option_labels_snapshot']);
    }

    public function test_incomplete_answers_throw(): void
    {
        AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'سوال',
            'type' => AccountDeletionQuestionType::FreeText,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->expectException(BusinessRuleException::class);
        try {
            $this->survey->validateAndNormalizeAnswers($this->survey->activeQuestions(), []);
        } catch (BusinessRuleException $e) {
            $this->assertSame(ApiErrorCode::AccountDeletionSurveyIncomplete->value, $e->errorCode);
            throw $e;
        }
    }

    public function test_delete_account_persists_event_and_soft_deletes_user(): void
    {
        $member = User::factory()->withWallet()->create([
            'phone' => '+989121111111',
            'account_status' => AccountStatus::Active,
        ]);

        $question = AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'نظر',
            'type' => AccountDeletionQuestionType::FreeText,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $deleted = $this->survey->deleteAccount(
            $member,
            AccountDeletionConfirmation::PHRASE,
            [['question_id' => $question->id, 'free_text' => 'دیگر استفاده نمی‌کنم']],
        );

        $this->assertSame(AccountStatus::Deleted, $deleted->account_status);
        $this->assertSame(AccountDeletionConfirmation::REASON_SELF_DELETE, $deleted->deletion_reason);
        $this->assertSame($member->id, $deleted->deleted_by_id);
        $this->assertSame(1, AccountDeletionEvent::query()->count());
        $this->assertSame(1, AccountDeletionAnswer::query()->count());
        $this->assertSame('دیگر استفاده نمی‌کنم', AccountDeletionAnswer::query()->first()->free_text);
    }
}
