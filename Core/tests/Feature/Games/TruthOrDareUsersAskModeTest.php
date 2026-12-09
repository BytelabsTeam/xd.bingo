<?php

namespace Tests\Feature\Games;

use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareGameAction;
use App\Enums\TruthOrDareMode;
use App\Models\ProductSetting;
use App\Support\ApiErrorCode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\TruthOrDareTestHelpers;
use Tests\TestCase;

class TruthOrDareUsersAskModeTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;
    use TruthOrDareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowRetiredGamePlanFeatures();
        $this->seedTruthOrDareBasics();

        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::OpenAiApiToken->value],
            ['value' => ['v' => 'test-token'], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }

    public function test_users_ask_mode_assigns_roles_and_asker_can_continue(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();

        $game = $this->startUsersAskGame($userA, $session);
        $this->assertSame('asker_turn', $game['phase']);
        $this->assertNotNull($game['asker_id']);
        $this->assertNotNull($game['answerer_id']);
        $this->assertNotSame($game['asker_id'], $game['answerer_id']);

        $asker = $game['asker_id'] === $userA->id ? $userA : $userB;
        $answerer = $asker->id === $userA->id ? $userB : $userA;

        $askerView = $this->activeGame($asker, $session);
        $this->assertContains('continue', $askerView['allowed_actions']);
        $this->assertContains('ai_ask', $askerView['allowed_actions']);

        $answererView = $this->activeGame($answerer, $session);
        $this->assertNotContains('continue', $answererView['allowed_actions']);
        $this->assertContains('end_game', $answererView['allowed_actions']);

        $afterContinue = $this->gameAction($asker, $session, TruthOrDareGameAction::Continue->value);
        $this->assertSame('asker_turn', $afterContinue['phase']);
    }

    public function test_answerer_cannot_continue_or_ai_ask(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startUsersAskGame($userA, $session);

        $answerer = $game['answerer_id'] === $userA->id ? $userA : $userB;

        Sanctum::actingAs($answerer);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::Continue->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.invalid_action');

        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::AiAsk->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.invalid_action');
    }

    public function test_ai_ask_charges_coins_and_posts_system_message(): void
    {
        $this->setGamePrice(ProductSettingKey::TruthOrDareStartCoins, 0);
        $this->setGamePrice(ProductSettingKey::TruthOrDareAiAskCoins, 5);

        Http::fake([
            '*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'Tell me your secret hobby.']],
                ],
            ]),
        ]);

        [$userA, $userB, $session] = $this->directChatPair(balanceA: 20, balanceB: 20);
        $game = $this->startUsersAskGame($userA, $session);
        $asker = $game['asker_id'] === $userA->id ? $userA : $userB;

        $afterAi = $this->gameAction($asker, $session, TruthOrDareGameAction::AiAsk->value);
        $this->assertSame('discussion', $afterAi['phase']);

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'system_event' => 'TodAiQuestionAsked',
            'body' => 'Tell me your secret hobby.',
        ]);
    }

    public function test_ai_generate_question_endpoint_charges_and_posts_message(): void
    {
        $this->setGamePrice(ProductSettingKey::TruthOrDareStartCoins, 0);
        $this->setGamePrice(ProductSettingKey::TruthOrDareAiAskCoins, 5);

        Http::fake([
            '*' => Http::response([
                'choices' => [
                    ['message' => ['content' => 'What is your biggest fear?']],
                ],
            ]),
        ]);

        [$userA, $userB, $session] = $this->directChatPair(balanceA: 20, balanceB: 20);
        $game = $this->startUsersAskGame($userA, $session);
        $asker = $game['asker_id'] === $userA->id ? $userA : $userB;

        Sanctum::actingAs($asker);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/ai-generate-question")
            ->assertOk()
            ->assertJsonPath('data.phase', 'discussion');

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'system_event' => 'TodAiQuestionAsked',
            'body' => 'What is your biggest fear?',
        ]);
    }

    public function test_ai_ask_fails_when_openai_not_configured(): void
    {
        ProductSetting::query()->where('key', ProductSettingKey::OpenAiApiToken->value)->delete();
        Cache::forget('product_settings:all');

        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startUsersAskGame($userA, $session);
        $asker = $game['asker_id'] === $userA->id ? $userA : $userB;

        Sanctum::actingAs($asker);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::AiAsk->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', ApiErrorCode::GameAiUnavailable->value);
    }

    public function test_moderator_actions_rejected_in_users_ask_mode(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $game = $this->startUsersAskGame($userA, $session);
        $asker = $game['asker_id'] === $userA->id ? $userA : $userB;

        Sanctum::actingAs($asker);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/action", [
            'action' => TruthOrDareGameAction::ChooseCategory->value,
            'category_code' => 'truth',
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.invalid_action');
    }
}
