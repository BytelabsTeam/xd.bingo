<?php

namespace Tests\Feature\Account;

use App\Enums\AccountDeletionQuestionType;
use App\Enums\AccountStatus;
use App\Enums\PaymentGateway;
use App\Enums\PaymentStatus;
use App\Models\AccountDeletionEvent;
use App\Models\AccountDeletionQuestion;
use App\Models\AccountDeletionQuestionOption;
use App\Models\Payment;
use App\Models\User;
use App\Support\AccountDeletionConfirmation;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MemberAccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('account_deletion_question_options')->delete();
        DB::table('account_deletion_questions')->delete();
    }

    /**
     * @return array{0: AccountDeletionQuestion, 1: AccountDeletionQuestionOption}
     */
    private function seedSingleChoiceSurvey(): array
    {
        $question = AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'دلیل اصلی حذف؟',
            'type' => AccountDeletionQuestionType::SingleChoice,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $option = AccountDeletionQuestionOption::query()->create([
            'question_id' => $question->id,
            'label_fa' => 'پیدا نکردن پارتنر',
            'sort_order' => 0,
            'is_active' => true,
        ]);
        AccountDeletionQuestionOption::query()->create([
            'question_id' => $question->id,
            'label_fa' => 'سایر',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        return [$question, $option];
    }

    public function test_survey_lists_active_questions(): void
    {
        [$question] = $this->seedSingleChoiceSurvey();
        AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'غیرفعال',
            'type' => AccountDeletionQuestionType::FreeText,
            'sort_order' => 2,
            'is_active' => false,
        ]);

        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/account/deletion-survey')
            ->assertOk()
            ->assertJsonPath('confirmation_phrase', AccountDeletionConfirmation::PHRASE)
            ->assertJsonCount(1, 'questions')
            ->assertJsonPath('questions.0.id', $question->id)
            ->assertJsonCount(2, 'questions.0.options');
    }

    public function test_self_delete_happy_path(): void
    {
        [$question, $option] = $this->seedSingleChoiceSurvey();
        $member = User::factory()->withWallet()->create([
            'phone' => '+989121234567',
            'display_name' => 'Leaver',
        ]);
        Sanctum::actingAs($member);

        $this->postJson('/api/account/delete', [
            'confirmation' => AccountDeletionConfirmation::PHRASE,
            'answers' => [
                ['question_id' => $question->id, 'option_ids' => [$option->id]],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('account_status', AccountStatus::Deleted->value)
            ->assertJsonPath('deletion_reason', AccountDeletionConfirmation::REASON_SELF_DELETE);

        $member->refresh();
        $this->assertTrue($member->isDeleted());
        $this->assertNull($member->phone);
        $this->assertSame($member->id, $member->deleted_by_id);
        $this->assertSame(1, AccountDeletionEvent::query()->where('user_id', $member->id)->count());
    }

    public function test_wrong_confirmation_rejected(): void
    {
        [$question, $option] = $this->seedSingleChoiceSurvey();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/account/delete', [
            'confirmation' => 'delete',
            'answers' => [
                ['question_id' => $question->id, 'option_ids' => [$option->id]],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AccountDeletionConfirmationInvalid->value);
    }

    public function test_incomplete_survey_rejected(): void
    {
        $this->seedSingleChoiceSurvey();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/account/delete', [
            'confirmation' => AccountDeletionConfirmation::PHRASE,
            'answers' => [],
        ])->assertUnprocessable();
    }

    public function test_invalid_option_rejected(): void
    {
        [$question] = $this->seedSingleChoiceSurvey();
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/account/delete', [
            'confirmation' => AccountDeletionConfirmation::PHRASE,
            'answers' => [
                ['question_id' => $question->id, 'option_ids' => [999999]],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AccountDeletionSurveyInvalidAnswer->value);
    }

    public function test_admin_cannot_self_delete(): void
    {
        [$question, $option] = $this->seedSingleChoiceSurvey();
        $admin = User::factory()->create(['is_admin' => true]);
        Sanctum::actingAs($admin);

        $this->postJson('/api/account/delete', [
            'confirmation' => AccountDeletionConfirmation::PHRASE,
            'answers' => [
                ['question_id' => $question->id, 'option_ids' => [$option->id]],
            ],
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::AccountDeletionAdminForbidden->value);
    }

    public function test_phone_can_re_register_after_self_delete(): void
    {
        [$question, $option] = $this->seedSingleChoiceSurvey();
        $phone = '+989129999999';
        $member = User::factory()->create(['phone' => $phone]);
        Sanctum::actingAs($member);

        $this->postJson('/api/account/delete', [
            'confirmation' => AccountDeletionConfirmation::PHRASE,
            'answers' => [
                ['question_id' => $question->id, 'option_ids' => [$option->id]],
            ],
        ])->assertOk();

        $this->assertNull($member->fresh()->phone);
        $this->assertFalse(
            User::query()->where('phone', $phone)->where('account_status', AccountStatus::Active)->exists(),
        );

        $replacement = User::factory()->create(['phone' => $phone]);
        $this->assertSame($phone, $replacement->phone);
        $this->assertSame(AccountStatus::Active, $replacement->account_status);
    }

    public function test_ledger_preserved_after_self_delete(): void
    {
        [$question, $option] = $this->seedSingleChoiceSurvey();
        $member = User::factory()->withWallet()->create();
        Payment::query()->create([
            'user_id' => $member->id,
            'gateway' => PaymentGateway::Mock,
            'status' => PaymentStatus::Paid,
            'amount_irr' => 100000,
            'paid_at' => now(),
            'created_at' => now(),
        ]);

        Sanctum::actingAs($member);
        $this->postJson('/api/account/delete', [
            'confirmation' => AccountDeletionConfirmation::PHRASE,
            'answers' => [
                ['question_id' => $question->id, 'option_ids' => [$option->id]],
            ],
        ])->assertOk();

        $this->assertSame(1, Payment::query()->where('user_id', $member->id)->count());
    }
}
