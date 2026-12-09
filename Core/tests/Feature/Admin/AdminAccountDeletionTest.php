<?php

namespace Tests\Feature\Admin;

use App\Enums\AccountDeletionQuestionType;
use App\Models\AccountDeletionAnswer;
use App\Models\AccountDeletionEvent;
use App\Models\AccountDeletionQuestion;
use App\Models\User;
use App\Support\AccountDeletionConfirmation;

class AdminAccountDeletionTest extends AdminTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\DB::table('account_deletion_question_options')->delete();
        \Illuminate\Support\Facades\DB::table('account_deletion_questions')->delete();
    }

    public function test_question_crud_and_reorder(): void
    {
        $this->actingAsAdmin();

        $created = $this->postJson('/api/admin/account-deletion/questions', [
            'prompt_fa' => 'چرا؟',
            'type' => AccountDeletionQuestionType::SingleChoice->value,
            'sort_order' => 2,
            'is_active' => true,
            'options' => [
                ['label_fa' => 'الف', 'sort_order' => 0],
                ['label_fa' => 'ب', 'sort_order' => 1],
            ],
        ])
            ->assertCreated()
            ->json();

        $id = $created['id'];

        $this->putJson("/api/admin/account-deletion/questions/{$id}", [
            'prompt_fa' => 'چرا حذف؟',
            'is_active' => true,
        ])
            ->assertOk()
            ->assertJsonPath('prompt_fa', 'چرا حذف؟');

        $second = $this->postJson('/api/admin/account-deletion/questions', [
            'prompt_fa' => 'امتیاز',
            'type' => AccountDeletionQuestionType::Scale->value,
            'sort_order' => 1,
            'scale_min' => 1,
            'scale_max' => 5,
        ])->assertCreated()->json('id');

        $this->postJson('/api/admin/account-deletion/questions/reorder', [
            'items' => [
                ['id' => $id, 'sort_order' => 0],
                ['id' => $second, 'sort_order' => 1],
            ],
        ])->assertOk();

        $list = $this->getJson('/api/admin/account-deletion/questions')->assertOk()->json('data');
        $this->assertSame($id, $list[0]['id']);
        $this->assertSame($second, $list[1]['id']);

        $this->deleteJson("/api/admin/account-deletion/questions/{$second}")
            ->assertOk()
            ->assertJsonPath('deleted', true);
    }

    public function test_analytics_endpoint(): void
    {
        $this->actingAsAdmin();
        $user = User::factory()->create();
        $question = AccountDeletionQuestion::query()->create([
            'prompt_fa' => 'نظر',
            'type' => AccountDeletionQuestionType::FreeText,
            'sort_order' => 1,
            'is_active' => true,
        ]);
        $event = AccountDeletionEvent::query()->create(['user_id' => $user->id]);
        AccountDeletionAnswer::query()->create([
            'event_id' => $event->id,
            'question_id' => $question->id,
            'question_type' => AccountDeletionQuestionType::FreeText,
            'prompt_fa_snapshot' => 'نظر',
            'free_text' => 'خوب نبود',
        ]);

        $this->getJson('/api/admin/account-deletion/analytics')
            ->assertOk()
            ->assertJsonPath('total_deletions', 1)
            ->assertJsonPath('recent_free_text.0.free_text', 'خوب نبود');
    }

    public function test_admin_delete_still_works_without_survey(): void
    {
        $admin = $this->actingAsAdmin();
        $member = User::factory()->create();

        $this->postJson("/api/admin/members/{$member->id}/delete", [
            'reason' => 'ops',
        ])
            ->assertOk()
            ->assertJsonPath('deletion_reason', 'ops')
            ->assertJsonPath('deleted_by.id', $admin->id);

        $this->assertNotSame(
            AccountDeletionConfirmation::REASON_SELF_DELETE,
            $member->fresh()->deletion_reason,
        );
        $this->assertSame(0, AccountDeletionEvent::query()->count());
    }
}
