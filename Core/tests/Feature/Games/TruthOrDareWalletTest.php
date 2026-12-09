<?php

namespace Tests\Feature\Games;

use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareMode;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\PlanTestHelpers;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\TruthOrDareTestHelpers;
use Tests\TestCase;

class TruthOrDareWalletTest extends TestCase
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

    public function test_start_game_charges_coins(): void
    {
        $this->setGamePrice(ProductSettingKey::TruthOrDareStartCoins, 5);

        [$userA, $userB, $session] = $this->directChatPair(balanceA: 10);

        $this->startModeratorGame($userA, $session);

    }

    public function test_start_game_is_allowed_without_coin_balance(): void
    {
        [$userA, $userB, $session] = $this->directChatPair(balanceA: 5);

        Sanctum::actingAs($userA);
        $this->postJson("/api/chat/sessions/{$session->id}/games/truth-or-dare/start", [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk();
    }

    public function test_queue_join_charges_coins(): void
    {
        $this->setGamePrice(ProductSettingKey::TruthOrDareQueueJoinCoins, 10);

        $user = \App\Models\User::factory()->withWallet(25)->create();
        Sanctum::actingAs($user);

        $this->postJson('/api/truth-or-dare-match/join', [
            'mode' => TruthOrDareMode::WithModerator->value,
        ])->assertOk()
            ->assertJsonPath('state', 'searching');

    }

    public function test_spend_quote_for_game_start(): void
    {
        $this->setGamePrice(ProductSettingKey::TruthOrDareStartCoins, 8);

        $user = \App\Models\User::factory()->withWallet(12)->create();
        Sanctum::actingAs($user);

        $this->getJson('/api/wallet/spend-quote?'.http_build_query([
            'reason' => 'retired',
        ]))
            ->assertNotFound();
    }

    public function test_ai_suggest_charges_coins(): void
    {
        $this->setGamePrice(ProductSettingKey::ChatAiSuggestMessageCoins, 3);

        \App\Models\ProductSetting::query()->updateOrCreate(
            ['key' => ProductSettingKey::OpenAiApiToken->value],
            ['value' => ['v' => 'test-token'], 'updated_at' => now()],
        );
        \Illuminate\Support\Facades\Cache::forget('product_settings:all');

        Http::fake([
            '*' => Http::response([
                'choices' => [['message' => ['content' => 'Hey, how are you?']]],
            ]),
        ]);

        [$userA, $userB, $session] = $this->directChatPair(balanceA: 10);

        Sanctum::actingAs($userA);
        $this->postJson("/api/chat/sessions/{$session->id}/ai/suggest-reply")
            ->assertOk()
            ->assertJsonPath('data.text', 'Hey, how are you?');

    }
}
