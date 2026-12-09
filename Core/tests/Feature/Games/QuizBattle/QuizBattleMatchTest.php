<?php

namespace Tests\Feature\Games\QuizBattle;

use App\Enums\ChatProductLine;
use App\Enums\Gender;
use App\Enums\QuizBattleQueueStatus;
use App\Models\ChatGameSession;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Games\QuizBattle\QuizBattleMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\QuizBattleTestHelpers;
use Tests\TestCase;

class QuizBattleMatchTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;
    use QuizBattleTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowRetiredGamePlanFeatures();
        $this->seedQuizBattleBasics();
    }

    public function test_join_and_leave_queue(): void
    {
        $user = User::factory()->withWallet(10)->create(['gender' => Gender::Male]);
        Sanctum::actingAs($user);

        $this->postJson('/api/quiz-battle-match/join', [
            'opponent_gender' => Gender::Female->value,
        ])->assertOk()
            ->assertJsonPath('status', 'searching')
            ->assertJsonPath('opponent_gender', Gender::Female->value);

        $this->postJson('/api/quiz-battle-match/leave')
            ->assertOk()
            ->assertJsonPath('status', 'none');

        $this->assertDatabaseHas('quiz_battle_queue_entries', [
            'user_id' => $user->id,
            'status' => QuizBattleQueueStatus::Cancelled->value,
        ]);
    }

    public function test_gender_compatible_queue_creates_game_chat(): void
    {
        $male = User::factory()->withWallet(10)->create(['gender' => Gender::Male]);
        $female = User::factory()->withWallet(10)->create(['gender' => Gender::Female]);

        Sanctum::actingAs($male);
        $this->postJson('/api/quiz-battle-match/join', [
            'opponent_gender' => Gender::Female->value,
        ])->assertOk();

        Sanctum::actingAs($female);
        $this->postJson('/api/quiz-battle-match/join', [
            'opponent_gender' => Gender::Male->value,
        ])->assertOk();

        app(QuizBattleMatcher::class)->process();

        $session = ChatSession::query()->where('product_line', ChatProductLine::Game)->first();
        $this->assertNotNull($session);
        $this->assertTrue(
            ChatGameSession::query()->where('chat_session_id', $session->id)->where('status', 'active')->exists(),
        );
    }

    public function test_rematch_reactivates_existing_game_chat(): void
    {
        [$a, $b, $session] = $this->quizChatPair(
            productLine: ChatProductLine::Game,
        );
        $session->update(['status' => \App\Enums\ChatSessionStatus::Ended, 'ended_at' => now()]);

        Sanctum::actingAs($a);
        $this->postJson('/api/quiz-battle-match/join', ['opponent_gender' => Gender::Female->value])->assertOk();
        Sanctum::actingAs($b);
        $this->postJson('/api/quiz-battle-match/join', ['opponent_gender' => Gender::Male->value])->assertOk();

        app(QuizBattleMatcher::class)->process();

        $this->assertSame(1, ChatSession::query()->gameChat()->count());
        $this->assertDatabaseHas('chat_sessions', [
            'id' => $session->id,
            'status' => 'Active',
        ]);
    }
}
