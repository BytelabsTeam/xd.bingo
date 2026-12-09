<?php

namespace Tests\Feature\Games;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\TruthOrDareCategoryCode;
use App\Enums\TruthOrDareMode;
use App\Models\ChatSession;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Database\Seeders\TruthOrDareCategoriesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TruthOrDareStartTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowRetiredGamePlanFeatures();
        $this->seed([ProductSettingsSeeder::class, TruthOrDareCategoriesSeeder::class]);
    }

    public function test_start_game_in_direct_chat(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk()
            ->assertJsonPath('data.mode', TruthOrDareMode::WithModerator->value)
            ->assertJsonPath('data.status', 'active');

        $this->assertDatabaseHas('chat_game_sessions', [
            'chat_session_id' => $session->id,
            'status' => 'active',
        ]);
    }

    public function test_cannot_start_in_anonymous_link(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::AnonymousLink,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertStatus(422);
    }

    public function test_games_catalog_lists_truth_or_dare(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/games')
            ->assertOk()
            ->assertJsonPath('data.games.0.id', 'truth_or_dare');
    }

    public function test_cannot_start_second_game_while_one_is_active(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();

        Sanctum::actingAs($userA);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk();

        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::UsersAskEachOther->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.already_active');
    }

    public function test_non_member_cannot_start_game(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $outsider = User::factory()->create();
        

        Sanctum::actingAs($outsider);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertStatus(422);
    }

    /** @return array{0: User, 1: User, 2: ChatSession} */
    private function directChatPair(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($userA->id, $userB->id),
            'member_two_id' => max($userA->id, $userB->id),
            'started_at' => now(),
        ]);

        return [$userA, $userB, $session];
    }
}
