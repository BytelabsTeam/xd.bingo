<?php

namespace Tests\Feature\Safety;

use App\DTO\Chat\MessagePayload;
use App\DTO\Safety\BlockMemberData;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatOutboundPersistService;
use App\Services\Safety\GlobalBlockCache;
use App\Services\Safety\SafetyService;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class BlockDiscoveryAndChatTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_block_ends_shared_sessions_and_posts_blocked_system_message(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $blocker->id,
            'member_two_id' => $blocked->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($blocker);

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        $this->assertDatabaseHas('chat_sessions', [
            'id' => $session->id,
            'status' => ChatSessionStatus::Ended->value,
        ]);

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'system_event' => 'Blocked',
            'content_type' => MessageContentType::System->value,
        ]);

        $session->refresh();
        $this->assertNotNull($session->metadata['blocked_at'] ?? null);
        $this->assertSame($blocker->id, $session->metadata['blocked_by'] ?? null);
    }

    public function test_block_ends_all_shared_active_sessions_between_pair(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        $direct = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $blocker->id,
            'member_two_id' => $blocked->id,
            'started_at' => now(),
        ]);

        $random = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $blocked->id,
            'member_two_id' => $blocker->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($blocker);

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        $this->assertSame(ChatSessionStatus::Ended, $direct->fresh()->status);
        $this->assertSame(ChatSessionStatus::Ended, $random->fresh()->status);
        $this->assertSame(2, ChatMessage::query()->where('system_event', 'Blocked')->count());
    }

    public function test_blocked_pair_cannot_send_messages_in_existing_session(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $blocker->id,
            'member_two_id' => $blocked->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($blocker);

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        Sanctum::actingAs($blocked);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Should fail',
            'client_message_id' => (string) Str::uuid(),
        ])->assertUnprocessable()
            ->assertJsonPath('code', 'chat.cannot_send');
    }

    public function test_unmatch_then_block_does_not_post_duplicate_blocked_system_message(): void
    {
        $actor = User::factory()->create();
        $partner = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $actor->id,
            'member_two_id' => $partner->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($actor);

        $this->postJson("/api/chat/sessions/{$session->id}/unmatch")
            ->assertOk();

        $this->assertSame(1, ChatMessage::query()->where('system_event', 'Unmatched')->count());
        $this->assertSame(0, ChatMessage::query()->where('system_event', 'Blocked')->count());

        // Block is already applied by unmatch; calling again must stay idempotent.
        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $partner->id,
        ])->assertCreated();

        $this->assertSame(0, ChatMessage::query()->where('system_event', 'Blocked')->count());
        $this->assertSame(1, ChatMessage::query()->where('system_event', 'Unmatched')->count());
    }

    public function test_persist_skips_after_block(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $blocker->id,
            'member_two_id' => $blocked->id,
            'started_at' => now(),
        ]);

        app(SafetyService::class)->block($blocker, new BlockMemberData(blockedUserId: $blocked->id));

        $clientMessageId = (string) Str::uuid();
        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'late message',
            clientMessageId: $clientMessageId,
        );

        $result = app(ChatOutboundPersistService::class)->persist(
            $session->id,
            $blocked->id,
            $payload,
            microtime(true),
        );

        $this->assertSame('skipped', $result);
        $this->assertDatabaseMissing('chat_messages', [
            'session_id' => $session->id,
            'client_message_id' => $clientMessageId,
        ]);
    }

    public function test_block_write_through_cache_is_true(): void
    {
        $blocker = User::factory()->create();
        $blocked = User::factory()->create();

        Sanctum::actingAs($blocker);

        $this->postJson('/api/safety/blocks', [
            'blocked_user_id' => $blocked->id,
        ])->assertCreated();

        $cached = app(GlobalBlockCache::class)->get($blocker->id, $blocked->id);
        $this->assertTrue($cached);
        $this->assertTrue(app(SafetyService::class)->isBlocked($blocker, $blocked));
    }
}
