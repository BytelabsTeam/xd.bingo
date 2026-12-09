<?php

namespace Tests\Unit\Services\Admin;

use App\Enums\AccountDeletionQuestionType;
use App\Models\AccountDeletionAnswer;
use App\Models\AccountDeletionEvent;
use App\Models\AccountDeletionQuestion;
use App\Models\User;
use App\Services\Admin\AdminAccountDeletionAnalyticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminAccountDeletionAnalyticsServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_aggregates_from_snapshots_after_question_edit(): void
    {
        $user = User::factory()->create();
        $question = AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'دلیل جدید',
            'type' => AccountDeletionQuestionType::SingleChoice,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $event = AccountDeletionEvent::query()->create(['user_id' => $user->id]);
        AccountDeletionAnswer::query()->create([
            'event_id' => $event->id,
            'question_id' => $question->id,
            'question_type' => AccountDeletionQuestionType::SingleChoice,
            'prompt_fa_snapshot' => 'دلیل قدیمی',
            'selected_option_ids' => [11],
            'selected_option_labels_snapshot' => ['گران بود'],
            'free_text' => null,
            'scale_value' => null,
        ]);

        $question->update(['prompt_fa' => 'دلیل کاملاً عوض‌شده']);

        $analytics = app(AdminAccountDeletionAnalyticsService::class)->analytics();

        $this->assertSame(1, $analytics['total_deletions']);
        $this->assertSame('دلیل قدیمی', $analytics['questions'][0]['prompt_fa']);
        $this->assertSame('گران بود', $analytics['questions'][0]['options'][0]['label_fa']);
        $this->assertSame(1, $analytics['questions'][0]['options'][0]['count']);
    }
}
