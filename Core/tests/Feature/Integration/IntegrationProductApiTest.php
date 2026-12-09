<?php

namespace Tests\Feature\Integration;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\MatchPreference;
use App\Enums\MessageContentType;
use App\Enums\Platform;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Support\AiOnboardingTestSupport;
use Tests\TestCase;

class IntegrationProductApiTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_me_returns_wallet_referral_and_active_platform(): void
    {
        $this->withHeaders($this->baleHeaders('bale-me-structure'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => ['display_name' => 'Member'],
            ]))
            ->assertOk()
            ->assertJsonStructure([
                'id',
                'referral_code',
                'active_platform',
            ])
            ->assertJsonPath('active_platform', Platform::Bale->value);
    }

    public function test_send_and_list_chat_messages_via_integration(): void
    {
        $sender = User::factory()->create();
        $recipient = User::factory()->create();
        
        

        UserPlatform::query()->create([
            'user_id' => $sender->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-chat-sender',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        // Contract 5.16.0: POST send stays on HTTP allowlist even when member product HTTP is retired.
        config(['nahsenas.member_http_retired' => true]);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hi from Bale',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders('bale-chat-sender'))
            ->assertAccepted();

        // GET list remains retired in production mode.
        $this->getJson(
            '/api/chat/messages?session_id='.$session->id,
            $this->baleHeaders('bale-chat-sender'),
        )
            ->assertStatus(410)
            ->assertJsonPath('code', 'http.member_retired');

        // List still works when retirement is disabled (phpunit default / WS RPC path).
        config(['nahsenas.member_http_retired' => false]);

        $list = $this->getJson(
            '/api/chat/messages?session_id='.$session->id,
            $this->baleHeaders('bale-chat-sender'),
        );

        $list->assertOk();
        $messages = $list->json('data') ?? $list->json();
        $this->assertNotEmpty($messages);
    }

    public function test_send_message_without_active_session_returns_unprocessable(): void
    {
        $this->getJson('/api/account/me', $this->baleHeaders('bale-no-session'))->assertOk();

        $this->postJson('/api/chat/messages', [
            'session_id' => 99999,
            'content_type' => MessageContentType::Text->value,
            'body' => 'orphan',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders('bale-no-session'))
            ->assertUnprocessable();
    }

    public function test_join_queue_succeeds_after_ai_onboarding_requirements(): void
    {
        $meResponse = $this->withHeaders($this->telegramHeaders('tg-queue-ok'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => [
                    'display_name' => 'Queue User',
                    'gender' => Gender::Male->value,
                    'birth_date' => now()->subYears(25)->toDateString(),
                ],
            ]))
            ->assertOk();

        $user = User::query()->findOrFail($meResponse->json('id'));
        $user = AiOnboardingTestSupport::fulfillRequirements($user);
        app(\App\Services\Ai\AiOnboardingCompletionService::class)->complete($user);

        Sanctum::actingAs($user->fresh());

        $this->postJson('/api/random-match/join')
            ->assertOk()
            ->assertJsonPath('queue.match_preference', null);
    }

    public function test_join_queue_requires_ai_onboarding_via_integration(): void
    {
        $this->withHeaders($this->telegramHeaders('tg-queue-pending'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => [
                    'display_name' => 'Pending User',
                    'gender' => Gender::Male->value,
                    'birth_date' => now()->subYears(25)->toDateString(),
                ],
            ]))
            ->assertOk();

        $this->withHeaders($this->telegramHeaders('tg-queue-pending'))
            ->postJson('/api/random-match/join')
            ->assertUnprocessable()
            ->assertJsonPath('code', 'matching.onboarding_required');
    }

    public function test_join_queue_with_age_filter_without_birth_date_returns_unprocessable(): void
    {
        $this->withHeaders($this->baleHeaders('bale-no-birth'))
            ->json('GET', '/api/account/me', $this->memberSyncBody([
                'profile_snapshot' => [
                    'display_name' => 'No Birth',
                    'gender' => Gender::Male->value,
                ],
            ]))
            ->assertOk();

        $this->postJson('/api/random-match/join', [
            'match_preference' => MatchPreference::Anyone->value,
            'age_min' => 20,
            'age_max' => 30,
        ], $this->baleHeaders('bale-no-birth'))
            ->assertUnprocessable();
    }

    public function test_wallet_balance_via_integration(): void
    {
        $me = $this->getJson('/api/account/me', $this->baleHeaders('bale-wallet'))->assertOk();

        // wallet removed

        $this->getJson('/api/plans/me', $this->baleHeaders('bale-wallet'))
            ->assertOk()
            ->assertJsonPath('subscription.plan.code', 'free');
    }

    public function test_discovery_page_two_is_free_when_balance_is_zero(): void
    {
        $viewer = User::factory()->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => \App\Enums\Gender::Male,
        ]);
        
        UserPlatform::query()->create([
            'user_id' => $viewer->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-discovery-poor',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        app(\App\Services\Settings\ProductSettingsService::class)->setMany([
            \App\Enums\ProductSettingKey::DiscoveryPageSize->value => 10,
        ]);

        User::factory()->count(25)->create([
            'onboarding_completed' => true,
            'account_status' => AccountStatus::Active,
            'gender' => \App\Enums\Gender::Female,
            'last_active_at' => now(),
        ]);

        $headers = $this->baleHeaders('bale-discovery-poor');

        $this->getJson('/api/discovery/list?page=1', $headers)->assertOk();
        $this->getJson('/api/discovery/list?page=2', $headers)
            ->assertOk()
            ->assertJsonPath('charged', false);
    }
}
