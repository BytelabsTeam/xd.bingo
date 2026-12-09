<?php

namespace Tests\Feature\Account;

use App\Enums\AccountStatus;
use App\Models\User;
use App\Services\Account\AccountDeletionSurveyService;
use App\Services\Realtime\RealtimeMemberHttpInvoker;
use App\Support\AccountDeletionConfirmation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberAccountDeletionRpcTest extends TestCase
{
    use RefreshDatabase;

    public function test_self_delete_via_rpc_invoker_with_default_survey(): void
    {
        $member = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'is_admin' => false,
            'phone' => '+989121000111',
        ]);

        $survey = app(AccountDeletionSurveyService::class);
        $questions = $survey->activeQuestions();
        $this->assertCount(4, $questions);

        $answers = [];
        foreach ($questions as $question) {
            $answers[] = match ($question->type->value) {
                'SingleChoice', 'MultiChoice' => [
                    'question_id' => $question->id,
                    'option_ids' => [(int) $question->options->first()->id],
                ],
                'Scale' => [
                    'question_id' => $question->id,
                    'scale_value' => 3,
                ],
                default => [
                    'question_id' => $question->id,
                    'free_text' => 'دیگر استفاده نمی‌کنم',
                ],
            };
        }

        $response = app(RealtimeMemberHttpInvoker::class)->invoke(
            $member,
            'POST',
            'account/delete',
            [
                'confirmation' => AccountDeletionConfirmation::PHRASE,
                'answers' => $answers,
            ],
            'Web',
        );

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getContent());
        $this->assertSame(AccountStatus::Deleted, $member->fresh()->account_status);
    }
}
