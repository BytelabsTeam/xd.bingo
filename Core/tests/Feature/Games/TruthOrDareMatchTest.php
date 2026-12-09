<?php

namespace Tests\Feature\Games;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareMode;
use App\Enums\TruthOrDareQueueStatus;
use App\Models\ChatGameSession;
use App\Models\ChatSession;
use App\Models\TruthOrDareQueueEntry;
use App\Services\Games\TruthOrDare\TruthOrDareMatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\TruthOrDareTestHelpers;
use Tests\TestCase;

class TruthOrDareMatchTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;
    use TruthOrDareTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowRetiredGamePlanFeatures();
        $this->seedTruthOrDareBasics();
    }

    public function test_join_and_leave_queue(): void
    {
        $user = \App\Models\User::factory()->withWallet(50)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/truth-or-dare-match/join', [
            'mode' => TruthOrDareMode::UsersAskEachOther->value,
        ])->assertOk()
            ->assertJsonPath('state', 'searching')
            ->assertJsonPath('mode', TruthOrDareMode::UsersAskEachOther->value);

        $this->assertDatabaseHas('truth_or_dare_queue_entries', [
            'user_id' => $user->id,
            'status' => TruthOrDareQueueStatus::Searching->value,
        ]);

        $this->postJson('/api/truth-or-dare-match/leave')
            ->assertOk()
            ->assertJsonPath('state', 'none');

        $this->assertDatabaseHas('truth_or_dare_queue_entries', [
            'user_id' => $user->id,
            'status' => TruthOrDareQueueStatus::Cancelled->value,
        ]);
    }

    public function test_cannot_join_queue_twice(): void
    {
        $user = \App\Models\User::factory()->withWallet(50)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/truth-or-dare-match/join', [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk();

        $this->postJson('/api/truth-or-dare-match/join', [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertStatus(422)
            ->assertJsonPath('code', 'game.already_in_queue');
    }

    public function test_queue_join_is_allowed_without_coin_balance(): void
    {
        $user = \App\Models\User::factory()->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/truth-or-dare-match/join', [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk()
            ->assertJsonPath('state', 'searching');
    }

    public function test_matcher_pairs_users_with_same_mode(): void
    {
        $userA = \App\Models\User::factory()->withWallet(50)->create();
        $userB = \App\Models\User::factory()->withWallet(50)->create();

        TruthOrDareQueueEntry::query()->create([
            'user_id' => $userA->id,
            'mode' => TruthOrDareMode::WithModerator,
            'status' => TruthOrDareQueueStatus::Searching,
            'join_cost_coins' => 0,
            'joined_at' => now()->subMinute(),
        ]);
        TruthOrDareQueueEntry::query()->create([
            'user_id' => $userB->id,
            'mode' => TruthOrDareMode::WithModerator,
            'status' => TruthOrDareQueueStatus::Searching,
            'join_cost_coins' => 0,
            'joined_at' => now(),
        ]);

        app(TruthOrDareMatcher::class)->process();

        $session = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectChat)
            ->where('status', ChatSessionStatus::Active)
            ->first();

        $this->assertNotNull($session);
        $this->assertTrue(
            $session->includesUser($userA) && $session->includesUser($userB),
        );

        $this->assertDatabaseHas('truth_or_dare_queue_entries', [
            'user_id' => $userA->id,
            'status' => TruthOrDareQueueStatus::Matched->value,
            'matched_session_id' => $session->id,
        ]);

        $this->assertDatabaseHas('chat_game_sessions', [
            'chat_session_id' => $session->id,
            'status' => 'active',
            'mode' => TruthOrDareMode::WithModerator->value,
        ]);
    }

    public function test_matcher_does_not_pair_different_modes(): void
    {
        $userA = \App\Models\User::factory()->create();
        $userB = \App\Models\User::factory()->create();

        TruthOrDareQueueEntry::query()->create([
            'user_id' => $userA->id,
            'mode' => TruthOrDareMode::WithModerator,
            'status' => TruthOrDareQueueStatus::Searching,
            'join_cost_coins' => 0,
            'joined_at' => now(),
        ]);
        TruthOrDareQueueEntry::query()->create([
            'user_id' => $userB->id,
            'mode' => TruthOrDareMode::UsersAskEachOther,
            'status' => TruthOrDareQueueStatus::Searching,
            'join_cost_coins' => 0,
            'joined_at' => now(),
        ]);

        app(TruthOrDareMatcher::class)->process();

        $this->assertSame(0, ChatGameSession::query()->count());
        $this->assertDatabaseHas('truth_or_dare_queue_entries', [
            'user_id' => $userA->id,
            'status' => TruthOrDareQueueStatus::Searching->value,
        ]);
    }

    public function test_matcher_reuses_existing_direct_chat_session(): void
    {
        [$userA, $userB, $existing] = $this->directChatPair();

        TruthOrDareQueueEntry::query()->create([
            'user_id' => $userA->id,
            'mode' => TruthOrDareMode::WithModerator,
            'status' => TruthOrDareQueueStatus::Searching,
            'join_cost_coins' => 0,
            'joined_at' => now()->subMinute(),
        ]);
        TruthOrDareQueueEntry::query()->create([
            'user_id' => $userB->id,
            'mode' => TruthOrDareMode::WithModerator,
            'status' => TruthOrDareQueueStatus::Searching,
            'join_cost_coins' => 0,
            'joined_at' => now(),
        ]);

        app(TruthOrDareMatcher::class)->process();

        $this->assertSame(1, ChatSession::query()->where('product_line', ChatProductLine::DirectChat)->count());
        $this->assertDatabaseHas('truth_or_dare_queue_entries', [
            'user_id' => $userA->id,
            'matched_session_id' => $existing->id,
        ]);
    }
}
