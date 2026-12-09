<?php

namespace Tests\Feature\Features;

use App\Enums\ChatGameSessionStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\GameType;
use App\Enums\ProductFeature;
use App\Enums\ProductGame;
use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareMode;
use App\Models\ChatGameSession;
use App\Models\ChatSession;
use App\Models\ProductSetting;
use App\Models\User;
use App\Support\ApiErrorCode;
use Database\Seeders\ProductSettingsSeeder;
use Database\Seeders\TruthOrDareCategoriesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Illuminate\Support\Facades\Cache;
use Laravel\Sanctum\Sanctum;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class FeatureGateTest extends TestCase
{
    use RefreshDatabase;
    use PlanTestHelpers;

    protected function setUp(): void
    {
        parent::setUp();
        $this->allowRetiredGamePlanFeatures();
        $this->seed([ProductSettingsSeeder::class, TruthOrDareCategoriesSeeder::class]);
    }

    public function test_disabled_random_match_blocks_queue_join(): void
    {
        $user = $this->queueReadyUser();
        // wallet removed
        $this->setFeatureMap(['random_match' => false]);

        Sanctum::actingAs($user);

        $this->postJson('/api/random-match/join', [])
            ->assertStatus(503)
            ->assertJsonPath('code', ApiErrorCode::FeatureDisabled->value)
            ->assertJsonPath('params.feature', ProductFeature::RandomMatch->value);
    }

    public function test_beta_user_bypasses_disabled_random_match_gate(): void
    {
        $user = User::factory()->create(['is_beta' => true]);
        $this->setFeatureMap(['random_match' => false]);

        $gate = app(\App\Services\Features\FeatureGateService::class);

        $this->assertTrue($gate->canUseFeature($user, ProductFeature::RandomMatch));
    }

    public function test_disabled_support_blocks_session_for_non_beta(): void
    {
        $user = User::factory()->create(['is_beta' => false]);
        $this->setFeatureMap(['support' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/support/session')
            ->assertStatus(503)
            ->assertJsonPath('code', ApiErrorCode::FeatureDisabled->value)
            ->assertJsonPath('params.feature', ProductFeature::Support->value);
    }

    public function test_beta_user_bypasses_disabled_support_gate(): void
    {
        $user = User::factory()->create(['is_beta' => true]);
        $this->setFeatureMap(['support' => false]);

        $gate = app(\App\Services\Features\FeatureGateService::class);

        $this->assertTrue($gate->canUseFeature($user, ProductFeature::Support));
    }

    public function test_active_random_match_chat_can_still_send_messages_when_disabled(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        $this->setFeatureMap(['random_match' => false]);
        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => 'Text',
            'body' => 'Still chatting',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();
    }

    public function test_disabled_truth_or_dare_blocks_new_start(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();

        $this->setGameMap([
            'truth_or_dare' => false,
            'truth_or_dare_ai_ask' => false,
        ]);
        $this->setFeatureMap(['games' => false]);

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertStatus(503)
            ->assertJsonPath('code', ApiErrorCode::FeatureDisabled->value);
    }

    public function test_active_truth_or_dare_game_remains_readable_when_disabled(): void
    {
        [$userA, $userB, $session] = $this->directChatPair();
        $game = ChatGameSession::query()->create([
            'chat_session_id' => $session->id,
            'game_type' => GameType::TruthOrDare,
            'mode' => TruthOrDareMode::WithModerator,
            'status' => ChatGameSessionStatus::Active,
            'phase' => 'pick_player',
            'state' => ['consecutive_picks' => []],
            'started_by_id' => $userA->id,
            'started_at' => now(),
        ]);

        $this->setGameMap(['truth_or_dare' => false]);
        $this->setFeatureMap(['games' => false]);

        Sanctum::actingAs($userA);

        $this->getJson("/api/chat/sessions/{$session->id}/games/active")
            ->assertOk()
            ->assertJsonPath('data.id', $game->id);
    }

    public function test_disabled_discovery_blocks_list(): void
    {
        $user = User::factory()->create(['onboarding_completed' => true]);
        $this->setFeatureMap(['discovery' => false]);

        Sanctum::actingAs($user);

        $this->getJson('/api/discovery/list?page=1')
            ->assertStatus(503)
            ->assertJsonPath('code', ApiErrorCode::FeatureDisabled->value);
    }

    /** @param  array<string, bool>  $overrides */
    private function setFeatureMap(array $overrides): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::FeaturesEnabled->value],
            ['value' => ['v' => array_merge(ProductFeature::defaults(), $overrides)], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
    }

    /** @param  array<string, bool>  $overrides */
    private function setGameMap(array $overrides): void
    {
        ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::GamesEnabled->value],
            ['value' => ['v' => array_merge(ProductGame::defaults(), $overrides)], 'updated_at' => now()],
        );
        Cache::forget('product_settings:all');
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

    /** @param  array<string, mixed>  $attributes */
    private function queueReadyUser(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        $user->update(['onboarding_completed' => true]);

        return $user->fresh();
    }
}
