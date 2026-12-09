<?php

namespace Tests\Feature\Integration;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MemberEventType;
use App\Enums\MessageContentType;
use App\Enums\Platform;
use App\Jobs\DispatchIntegrationWebhookJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Profile\ProfileService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationWebhookEventsTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    private function userWithBaleAndTelegram(): User
    {
        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-events-'.$user->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-events-'.$user->id,
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        return $user;
    }

    public function test_webhook_payload_includes_contract_fields(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = $this->userWithBaleAndTelegram();

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::WalletBalanceChanged,
            $user,
            ['balance' => 10],
        );

        Http::assertSent(fn ($request) => isset(
            $request['event_id'],
            $request['event_type'],
            $request['platform'],
            $request['external_user_id'],
            $request['occurred_at'],
            $request['data'],
        )
            && $request['event_type'] === 'WalletBalanceChanged'
            && $request['data']['balance'] === 10
            && $request['event_id'] !== '');
    }

    public function test_chat_webhook_for_web_active_platform_skips_messenger_http(): void
    {
        Http::fake();
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        $user = User::factory()->create(['active_platform' => Platform::Web]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-web-active',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $sender = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $user->id,
            'started_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hi',
            'created_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($user, $message);

        Http::assertNothingSent();
        Queue::assertNotPushed(DispatchIntegrationWebhookJob::class);
        $this->assertDatabaseHas('member_notifications', [
            'user_id' => $user->id,
            'event_type' => MemberEventType::ChatMessageReceived->value,
        ]);
    }

    public function test_anonymous_message_received_fans_out(): void
    {
        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $recipient = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-anon',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        app(ProfileService::class)->ensureAnonymousLinkSlug($recipient);

        $this->postJson('/api/anonymous-link/send', [
            'slug' => $recipient->fresh()->anonymous_link_slug,
            'content_type' => 'Text',
            'body' => 'anon hello',
        ])->assertCreated();

        Http::assertSent(fn ($request) => $request['event_type'] === 'AnonymousMessageReceived');
    }

    public function test_discovery_list_refreshed_can_be_dispatched(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = $this->userWithBaleAndTelegram();

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::DiscoveryListRefreshed,
            $user,
            ['period_id' => 'p1'],
        );

        Http::assertSentCount(2);
    }

    public function test_single_messenger_platform_receives_one_fan_out_request(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-only-fan',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::MatchFound,
            $user,
            ['session_id' => 1],
        );

        Http::assertSentCount(1);
    }

    public function test_system_chat_message_payload_includes_system_event(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        $recipient = User::factory()->create(['active_platform' => Platform::Bale]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-sys',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => ChatSession::query()->create([
                'product_line' => ChatProductLine::RandomMatch,
                'status' => ChatSessionStatus::Active,
                'member_one_id' => User::factory()->create()->id,
                'member_two_id' => $recipient->id,
                'started_at' => now(),
            ])->id,
            'sender_id' => $recipient->id,
            'content_type' => MessageContentType::System,
            'body' => 'Match found',
            'system_event' => 'MatchFound',
            'created_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($recipient, $message);

        Http::assertSent(fn ($request) => ($request['data']['system_event'] ?? null) === 'MatchFound');
    }

    public function test_event_ids_are_unique_per_dispatch(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = $this->userWithBaleAndTelegram();

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            MemberEventType::ChatRequestReceived,
            $user,
            ['request_id' => 1],
        );

        $ids = collect(Http::recorded())
            ->map(fn (array $record) => $record[0]['event_id'] ?? null)
            ->filter()
            ->all();

        $this->assertCount(2, $ids);
        $this->assertCount(2, array_unique($ids));
    }

    public function test_active_platform_without_platform_link_skips_webhook(): void
    {
        Http::fake();
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        $user = User::factory()->create(['active_platform' => Platform::Bale]);

        $message = ChatMessage::query()->create([
            'session_id' => ChatSession::query()->create([
                'product_line' => ChatProductLine::RandomMatch,
                'status' => ChatSessionStatus::Active,
                'member_one_id' => User::factory()->create()->id,
                'member_two_id' => $user->id,
                'started_at' => now(),
            ])->id,
            'sender_id' => User::factory()->create()->id,
            'content_type' => MessageContentType::Text,
            'body' => 'x',
            'created_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($user, $message);

        Http::assertNothingSent();
        Queue::assertNotPushed(DispatchIntegrationWebhookJob::class);
    }

    public function test_send_message_queues_webhook_without_delivery_error_in_response(): void
    {
        Queue::fake([DispatchIntegrationWebhookJob::class]);

        $recipient = User::factory()->create(['active_platform' => Platform::Telegram]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-fail',
            'linked_at' => now(),
            'last_seen_at' => now(),
        ]);

        $sender = User::factory()->create();
        
        

        UserPlatform::query()->create([
            'user_id' => $sender->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-sender-fail',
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

        $response = $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'delivery fail test',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ], $this->baleHeaders('bale-sender-fail'));

        $response->assertAccepted()
            ->assertJsonMissingPath('error.delivery');

        Queue::assertPushed(DispatchIntegrationWebhookJob::class, 1);
    }
}
