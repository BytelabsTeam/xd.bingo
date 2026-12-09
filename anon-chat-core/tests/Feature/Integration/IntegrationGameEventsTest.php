<?php

namespace Tests\Feature\Integration;

use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Enums\TruthOrDareMode;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Integration\IntegrationEventDispatcher;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationGameEventsTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    private function userWithBale(): User
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-game-'.$user->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user;
    }

    public function test_game_started_webhook_payload(): void
    {
        Http::fake([self::BALE_WEBHOOK_URL => Http::response('', 200)]);

        $user = $this->userWithBale();

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::GameStarted,
            $user,
            [
                'session_id' => 42,
                'game_session_id' => 7,
                'mode' => TruthOrDareMode::WithModerator->value,
            ],
        );

        Http::assertSent(fn ($request) => $request['event_type'] === 'GameStarted'
            && $request['data']['session_id'] === 42
            && $request['data']['game_session_id'] === 7
            && $request['data']['mode'] === TruthOrDareMode::WithModerator->value);
    }

    public function test_game_ended_webhook_payload(): void
    {
        Http::fake([self::BALE_WEBHOOK_URL => Http::response('', 200)]);

        $user = $this->userWithBale();

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::GameEnded,
            $user,
            ['session_id' => 55, 'game_session_id' => 9],
        );

        Http::assertSent(fn ($request) => $request['event_type'] === 'GameEnded'
            && $request['data']['session_id'] === 55
            && $request['data']['game_session_id'] === 9);
    }

    public function test_truth_or_dare_match_found_webhook_payload(): void
    {
        Http::fake([self::BALE_WEBHOOK_URL => Http::response('', 200)]);

        $user = $this->userWithBale();

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::TruthOrDareMatchFound,
            $user,
            [
                'session_id' => 88,
                'partner_user_id' => 99,
                'mode' => TruthOrDareMode::UsersAskEachOther->value,
            ],
        );

        Http::assertSent(fn ($request) => $request['event_type'] === 'TruthOrDareMatchFound'
            && $request['data']['session_id'] === 88
            && $request['data']['partner_user_id'] === 99
            && $request['data']['mode'] === TruthOrDareMode::UsersAskEachOther->value);
    }
}
