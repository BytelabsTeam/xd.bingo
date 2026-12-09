<?php

namespace Tests\Feature\Games;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareCategoryCode;
use App\Enums\TruthOrDareGameAction;
use App\Enums\TruthOrDareMode;
use App\Models\ChatGameSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\TruthOrDareQuestionCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\TruthOrDareTestHelpers;
use Tests\TestCase;

class TruthOrDareModeratorModeTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;
    use TruthOrDareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowRetiredGamePlanFeatures();
        $this->seedTruthOrDareBasics();
        $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'What is your favorite color?', 'رنگ مورد علاقه‌ات چیه؟');
        $this->seedQuestion(TruthOrDareCategoryCode::Truth, 'What is your dream job?', 'شغل رویایی‌ات چیه؟');
    }

    public function test_full_moderator_turn_flow(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();

        $game = $this->startModeratorGame($userA, $session);
        $this->assertSame('active', $game['status']);
        $this->assertSame('pick_category', $game['phase']);

        $activeUserId = $game['active_user_id'];
        $activeUser = $activeUserId === $userA->id ? $userA : $userB;
        $passiveUser = $activeUserId === $userA->id ? $userB : $userA;

        $passiveView = $this->activeGame($passiveUser, $session);
        $this->assertContains('end_game', $passiveView['allowed_actions']);
        $this->assertNotContains('choose_category', $passiveView['allowed_actions']);

        $afterCategory = $this->gameAction($activeUser, $session, TruthOrDareGameAction::ChooseCategory->value, [
            'category_code' => TruthOrDareCategoryCode::Truth->value,
        ]);
        $this->assertSame('question_shown', $afterCategory['phase']);
        $this->assertNotNull($afterCategory['question_id']);

        $firstQuestionId = $afterCategory['question_id'];

        $afterReshuffle = $this->gameAction($activeUser, $session, TruthOrDareGameAction::Reshuffle->value);
        $this->assertSame('question_shown', $afterReshuffle['phase']);
        $this->assertNotNull($afterReshuffle['question_id']);

        $afterAnswered = $this->gameAction($activeUser, $session, TruthOrDareGameAction::Answered->value);
        $this->assertSame('awaiting_continue', $afterAnswered['phase']);

        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::Reshuffle->value,
        ])->assertStatus(422);

        $afterContinue = $this->gameAction($activeUser, $session, TruthOrDareGameAction::Continue->value);
        $this->assertSame('pick_category', $afterContinue['phase']);

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'system_event' => 'TodGameStarted',
        ]);
        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'system_event' => 'TodQuestionPresented',
        ]);

        $this->assertGreaterThan(0, ChatMessage::query()
            ->where('session_id', $session->id)
            ->whereNotNull('metadata')
            ->count());
    }

    public function test_partner_can_end_game(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $this->startModeratorGame($userA, $session);

        $ended = $this->gameAction($userB, $session, TruthOrDareGameAction::EndGame->value);
        $this->assertSame('ended', $ended['status']);
        $this->assertSame([], $ended['allowed_actions']);

        $this->assertDatabaseHas('chat_game_sessions', [
            'chat_session_id' => $session->id,
            'status' => 'ended',
            'ended_by_id' => $userB->id,
        ]);
    }

    public function test_wrong_player_cannot_choose_category(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startModeratorGame($userA, $session);

        $passive = $game['active_user_id'] === $userA->id ? $userB : $userA;

        Sanctum::actingAs($passive);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::ChooseCategory->value,
            'category_code' => TruthOrDareCategoryCode::Truth->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.invalid_action');
    }

    public function test_inactive_category_is_rejected(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startModeratorGame($userA, $session);
        $active = $game['active_user_id'] === $userA->id ? $userA : $userB;

        TruthOrDareQuestionCategory::query()
            ->where('code', TruthOrDareCategoryCode::Dare)
            ->update(['is_active' => false]);

        Sanctum::actingAs($active);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::ChooseCategory->value,
            'category_code' => TruthOrDareCategoryCode::Dare->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.invalid_category');
    }

    public function test_no_questions_in_category_returns_error(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startModeratorGame($userA, $session);
        $active = $game['active_user_id'] === $userA->id ? $userA : $userB;

        Sanctum::actingAs($active);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::ChooseCategory->value,
            'category_code' => TruthOrDareCategoryCode::DareAdult->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.no_questions');
    }

    public function test_action_without_active_game_fails(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();

        Sanctum::actingAs($userA);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::EndGame->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.not_active');
    }

    public function test_random_match_session_can_start_game(): void
    {
        [$userA, $userB, $session] = $this->directChatPair(productLine: ChatProductLine::RandomMatch);

        $game = $this->startModeratorGame($userA, $session);
        $this->assertSame('active', $game['status']);
    }
}
