<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatInboxListCache;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatListSessionsPerformanceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
        Cache::store(config('nahsenas.read_model_store', 'redis'))->flush();
    }

    public function test_list_sessions_uses_bounded_user_queries(): void
    {
        [$userA, $userB] = $this->seedUsersWithSessions(12);

        Sanctum::actingAs($userA);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/chat/sessions?per_page=50')->assertOk();

        $userQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains($query, 'from "users"'))
            ->count();

        $this->assertLessThanOrEqual(2, $userQueries);
    }

    public function test_list_sessions_does_not_query_reactions_table(): void
    {
        [$userA] = $this->seedUsersWithSessions(3);

        Sanctum::actingAs($userA);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->getJson('/api/chat/sessions?per_page=50')->assertOk();

        $reactionQueries = collect(DB::getQueryLog())
            ->pluck('query')
            ->filter(fn (string $query): bool => str_contains($query, 'chat_message_reactions'))
            ->count();

        $this->assertSame(0, $reactionQueries);
    }

    public function test_page_one_inbox_response_is_cached_in_redis(): void
    {
        [$userA] = $this->seedUsersWithSessions(2);
        $cache = app(ChatInboxListCache::class);

        Sanctum::actingAs($userA);

        $this->getJson('/api/chat/sessions?per_page=50')->assertOk();

        $this->assertNotNull($cache->get($userA->id, 50));
    }

    public function test_send_patches_inbox_cache_for_participants(): void
    {
        [$userA, $userB, $session] = $this->seedSingleSessionPair();
        $cache = app(ChatInboxListCache::class);

        Sanctum::actingAs($userA);
        $this->getJson('/api/chat/sessions?per_page=50')->assertOk();
        $this->assertNotNull($cache->get($userA->id, 50));

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Another',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $senderCache = $cache->get($userA->id, 50);

        $this->assertNotNull($senderCache);

        $senderRow = collect($senderCache['data'] ?? [])->firstWhere('session_id', $session->id);

        $this->assertSame('Another', $senderRow['last_message_preview'] ?? null);
        $this->assertTrue($senderRow['last_message_is_mine'] ?? false);
    }

    /**
     * @return array{0: User, 1: User}
     */
    private function seedUsersWithSessions(int $sessionCount): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        for ($i = 0; $i < $sessionCount; $i++) {
            $partner = User::factory()->create();
            

            $session = ChatSession::query()->create([
                'product_line' => ChatProductLine::RandomMatch,
                'status' => ChatSessionStatus::Active,
                'member_one_id' => $userA->id,
                'member_two_id' => $partner->id,
                'started_at' => now()->subMinutes($sessionCount - $i),
                'last_message_at' => now()->subMinutes($sessionCount - $i),
            ]);

            ChatMessage::query()->create([
                'session_id' => $session->id,
                'sender_id' => $partner->id,
                'content_type' => MessageContentType::Text,
                'body' => "Message {$i}",
                'created_at' => now()->subMinutes($sessionCount - $i),
            ]);

            app(\App\Services\Chat\ChatInboxService::class)->upsertForSession(
                $session->fresh(),
                ChatMessage::query()->where('session_id', $session->id)->latest('id')->first(),
            );
        }

        return [$userA, $userB];
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession}
     */
    private function seedSingleSessionPair(): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
            'last_message_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Hello',
            'created_at' => now(),
        ]);

        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($session, $message);

        return [$userA, $userB, $session];
    }
}
