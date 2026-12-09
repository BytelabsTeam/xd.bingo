<?php

namespace Tests\Feature\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageDeletedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatClientMessageIdempotencyStore;
use App\Services\Chat\ChatDeletedClientMessageTombstoneStore;
use App\Services\Chat\ChatMessageDeleteService;
use App\Services\Chat\ChatOutboundPersistService;
use App\Services\Chat\ChatOutboundPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMessageDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'log']);
    }

    public function test_sender_can_delete_own_message_via_rest(): void
    {
        Event::fake([ChatMessageDeletedBroadcast::class]);

        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userA);

        $this->deleteJson('/api/chat/messages/'.$message->id)
            ->assertOk()
            ->assertJsonPath('session_id', $session->id)
            ->assertJsonPath('message_id', $message->id);

        $this->assertSoftDeleted('chat_messages', ['id' => $message->id]);
        Event::assertDispatched(ChatMessageDeletedBroadcast::class);

        Sanctum::actingAs($userB);
        $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->assertJsonMissing(['id' => $message->id]);
    }

    public function test_non_sender_cannot_delete(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);

        $this->deleteJson('/api/chat/messages/'.$message->id)
            ->assertStatus(422)
            ->assertJsonPath('code', 'chat.cannot_delete_others');

        $this->assertDatabaseHas('chat_messages', [
            'id' => $message->id,
            'deleted_at' => null,
        ]);
    }

    public function test_system_message_cannot_be_deleted(): void
    {
        [$userA, $userB, $session] = $this->activeSession();

        $system = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => 'System',
            'system_event' => 'MatchFound',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->deleteJson('/api/chat/messages/'.$system->id)
            ->assertStatus(422)
            ->assertJsonPath('code', 'chat.cannot_delete_system');
    }

    public function test_delete_by_client_message_id_before_persist_blocks_resurrection(): void
    {
        Event::fake([ChatMessageDeletedBroadcast::class]);

        [$userA, $userB, $session] = $this->activeSession();
        $clientMessageId = (string) Str::uuid();

        Sanctum::actingAs($userA);

        $this->deleteJson('/api/chat/messages/by-client', [
            'session_id' => $session->id,
            'client_message_id' => $clientMessageId,
        ])->assertOk();

        $this->assertTrue(
            app(ChatDeletedClientMessageTombstoneStore::class)->has($session->id, $clientMessageId),
        );

        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'Should not appear',
            clientMessageId: $clientMessageId,
        );

        app(ChatOutboundPipeline::class)->tryAcceptOutboundMessage($userA, $session, $payload);

        $this->assertSame(
            0,
            ChatMessage::withTrashed()->where('session_id', $session->id)->where('body', 'Should not appear')->count(),
        );
    }

    public function test_delete_after_ephemeral_before_persist_skips_insert(): void
    {
        [$userA, $userB, $session] = $this->activeSession();
        $clientMessageId = (string) Str::uuid();

        app(ChatClientMessageIdempotencyStore::class)->markPending($session->id, $clientMessageId, $userA->id);

        app(ChatMessageDeleteService::class)->deleteByClientMessageId($userA, $session, $clientMessageId);

        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'Raced message',
            clientMessageId: $clientMessageId,
        );

        $result = app(ChatOutboundPersistService::class)->persist(
            $session->id,
            $userA->id,
            $payload,
            microtime(true),
        );

        $this->assertSame('skipped', $result);
        $this->assertSame(
            0,
            ChatMessage::withTrashed()->where('session_id', $session->id)->where('body', 'Raced message')->count(),
        );
    }

    public function test_persist_then_delete_soft_deletes_and_excludes_from_list(): void
    {
        Event::fake([ChatMessageDeletedBroadcast::class]);

        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();
        $clientMessageId = (string) Str::uuid();
        app(ChatClientMessageIdempotencyStore::class)->markPersisted($session->id, $clientMessageId, $message->id);

        Sanctum::actingAs($userA);
        $this->deleteJson('/api/chat/messages/by-client', [
            'session_id' => $session->id,
            'client_message_id' => $clientMessageId,
        ])->assertOk();

        $this->assertSoftDeleted('chat_messages', ['id' => $message->id]);

        Sanctum::actingAs($userB);
        $ids = collect($this->getJson('/api/chat/messages?session_id='.$session->id)->json('data'))
            ->pluck('id')
            ->all();
        $this->assertNotContains($message->id, $ids);
    }

    public function test_fetch_deleted_messages_returns_redis_log_only(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        app(ChatMessageDeleteService::class)->deleteByMessageId($userA, $message, null);

        $result = app(ChatMessageDeleteService::class)->fetchDeletedSince($userB, $session, 0);

        $this->assertNotEmpty($result['deletions']);
        $this->assertSame($message->id, $result['deletions'][0]['message_id']);
        $this->assertGreaterThan(0, $result['next_since']);

        $empty = app(ChatMessageDeleteService::class)->fetchDeletedSince($userB, $session, $result['next_since']);
        $this->assertSame([], $empty['deletions']);
    }

    public function test_inbox_rolls_back_to_previous_message_when_last_deleted(): void
    {
        [$userA, $userB, $session, $first] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userA);
        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Second',
            'client_message_id' => (string) Str::uuid(),
        ])->assertAccepted();

        $second = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', 'Second')
            ->firstOrFail();

        app(ChatMessageDeleteService::class)->deleteByMessageId($userA, $second);

        $inbox = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        $this->assertSame($first->id, $inbox->last_message_id);
    }

    public function test_reply_to_deleted_parent_is_null_in_list(): void
    {
        [$userA, $userB, $session, $parent] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);
        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Reply',
            'reply_to_message_id' => $parent->id,
            'client_message_id' => (string) Str::uuid(),
        ])->assertAccepted();

        $reply = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', 'Reply')
            ->firstOrFail();

        app(ChatMessageDeleteService::class)->deleteByMessageId($userA, $parent);

        Sanctum::actingAs($userB);
        $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->assertJsonFragment(['id' => $reply->id, 'body' => 'Reply'])
            ->assertJsonPath('data.0.reply_to', null);
    }

    public function test_with_trashed_still_loads_deleted_for_admin_style_query(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();
        app(ChatMessageDeleteService::class)->deleteByMessageId($userA, $message);

        $this->assertNull(ChatMessage::query()->find($message->id));
        $this->assertNotNull(ChatMessage::withTrashed()->find($message->id));
    }

    public function test_idempotent_double_delete(): void
    {
        Event::fake([ChatMessageDeletedBroadcast::class]);

        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userA);
        $this->deleteJson('/api/chat/messages/'.$message->id)->assertOk();
        $this->deleteJson('/api/chat/messages/'.$message->id)->assertNotFound();
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession}
     */
    private function activeSession(): array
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

        return [$userA, $userB, $session];
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession, 3: ChatMessage}
     */
    private function activeSessionWithMessage(): array
    {
        [$userA, $userB, $session] = $this->activeSession();

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) Str::uuid(),
        ])->assertAccepted();

        $message = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', 'Hello')
            ->firstOrFail();

        return [$userA, $userB, $session, $message];
    }
}
