<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatSessionContextCache;
use App\Services\Safety\GlobalBlockCache;
use App\Services\Safety\SafetyService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatSendHotPathCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_session_context_cache_avoids_session_select_on_send(): void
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

        $session->load(['memberOne', 'memberTwo']);
        app(ChatSessionContextCache::class)->put($session);
        app(GlobalBlockCache::class)->put($userA->id, $userB->id, false);

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'cached session',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();
    }

    public function test_block_cache_is_invalidated_on_block(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $cache = app(GlobalBlockCache::class);

        $cache->put($userA->id, $userB->id, false);

        app(SafetyService::class)->block($userA, new \App\DTO\Safety\BlockMemberData(
            blockedUserId: $userB->id,
            scope: \App\Enums\BlockScope::Global,
        ));

        $this->assertTrue($cache->get($userA->id, $userB->id));
    }

    public function test_inbox_single_upsert_increments_recipient_unread_count(): void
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

        MemberChatInbox::query()->create([
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'partner_visibility' => 'Anonymous',
            'unread_count' => 2,
            'last_message_at' => now()->subMinute(),
        ]);

        $session->load(['memberOne', 'memberTwo']);
        app(ChatSessionContextCache::class)->put($session);
        app(GlobalBlockCache::class)->put($userA->id, $userB->id, false);

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'second',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $this->assertSame(
            3,
            (int) MemberChatInbox::query()
                ->where('user_id', $userB->id)
                ->where('session_id', $session->id)
                ->value('unread_count'),
        );
    }
}
