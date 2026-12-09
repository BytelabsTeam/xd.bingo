<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatReactionEmoji;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMessageListCache;
use App\Services\Chat\ChatSessionAccessGuard;
use App\Services\Chat\ChatSessionChannelAuthCache;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatListMessagesPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        config(['broadcasting.default' => 'log']);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_list_messages_uses_lean_resource_shape(): void
    {
        [$session, $userA] = $this->seedSessionWithMessage();

        Sanctum::actingAs($userA);

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id.'&page=1');
        $response->assertOk();

        $message = $response->json('data.0');
        $this->assertIsArray($message);
        $this->assertArrayNotHasKey('media_url', $message);
        $this->assertArrayNotHasKey('media_recipient_state', $message);
        $this->assertArrayNotHasKey('realtime_payload_version', $message);
        $this->assertArrayHasKey('reactions', $message);
    }

    public function test_list_messages_batch_loads_reactions_with_single_query(): void
    {
        [$session, $userA, $userB] = $this->seedSessionWithTwoMessages();

        $message = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', 'First')
            ->firstOrFail();

        ChatMessageReaction::query()->create([
            'message_id' => $message->id,
            'user_id' => $userB->id,
            'emoji' => ChatReactionEmoji::Heart,
        ]);

        Sanctum::actingAs($userA);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id.'&page=1');
        $response->assertOk();

        $reactionQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains($query, 'chat_message_reactions'))
            ->count();

        $this->assertSame(1, $reactionQueries);
        $this->assertSame(
            ChatReactionEmoji::Heart->value,
            collect($response->json('data'))->firstWhere('body', 'First')['reactions'][0]['emoji'] ?? null,
        );
    }

    public function test_page_one_response_is_cached_in_redis(): void
    {
        [$session, $userA] = $this->seedSessionWithMessage();
        $cache = app(ChatMessageListCache::class);

        Sanctum::actingAs($userA);

        $this->getJson('/api/chat/messages?session_id='.$session->id.'&page=1')->assertOk();

        $this->assertNotNull($cache->get($session->id, $userA->id));
    }

    public function test_send_invalidates_page_one_cache_for_participants(): void
    {
        [$session, $userA, $userB] = $this->seedSessionWithMessage();
        $cache = app(ChatMessageListCache::class);

        Sanctum::actingAs($userA);
        $this->getJson('/api/chat/messages?session_id='.$session->id.'&page=1')->assertOk();
        $this->assertNotNull($cache->get($session->id, $userA->id));

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Another',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $this->assertNull($cache->get($session->id, $userA->id));
        $this->assertNull($cache->get($session->id, $userB->id));
    }

    public function test_session_channel_auth_cache_stores_access_decision(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $outsider = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        $cache = app(ChatSessionChannelAuthCache::class);
        $guard = app(ChatSessionAccessGuard::class);

        $this->assertNull($cache->get($session->id, $userA->id));

        $cache->put($session->id, $userA->id, $guard->userCanAccessSession($userA, $session));
        $cache->put($session->id, $outsider->id, $guard->userCanAccessSession($outsider, $session));

        $this->assertTrue($cache->get($session->id, $userA->id));
        $this->assertFalse($cache->get($session->id, $outsider->id));
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: User}
     */
    private function seedSessionWithMessage(): array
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

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Hello',
            'created_at' => now(),
        ]);

        return [$session, $userA, $userB];
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: User}
     */
    private function seedSessionWithTwoMessages(): array
    {
        [$session, $userA, $userB] = $this->seedSessionWithMessage();

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userB->id,
            'content_type' => MessageContentType::Text,
            'body' => 'First',
            'created_at' => now()->subMinute(),
        ]);

        return [$session, $userA, $userB];
    }
}
