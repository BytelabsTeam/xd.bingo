<?php

namespace Tests\Feature\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MediaKind;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageUpdatedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatClientMessageIdempotencyStore;
use App\Services\Chat\ChatMessageEditService;
use App\Services\Chat\ChatOutboundPersistService;
use App\Services\Chat\ChatPendingEditStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMessageEditTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'log']);
    }

    public function test_sender_can_edit_own_text_message_via_rest(): void
    {
        Event::fake([ChatMessageUpdatedBroadcast::class]);

        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userA);

        $this->patchJson('/api/chat/messages/'.$message->id, [
            'body' => 'Edited hello',
        ])
            ->assertOk()
            ->assertJsonPath('body', 'Edited hello')
            ->assertJsonPath('is_edited', true);

        $this->assertNotNull($message->fresh()->edited_at);
        Event::assertDispatched(ChatMessageUpdatedBroadcast::class);
    }

    public function test_non_sender_cannot_edit(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);

        $this->patchJson('/api/chat/messages/'.$message->id, [
            'body' => 'Nope',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'chat.cannot_edit_others');
    }

    public function test_system_message_cannot_be_edited(): void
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

        $this->patchJson('/api/chat/messages/'.$system->id, [
            'body' => 'Nope',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'chat.cannot_edit_system');
    }

    public function test_empty_body_is_rejected(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userA);

        $this->patchJson('/api/chat/messages/'.$message->id, [
            'body' => '   ',
        ])
            ->assertStatus(422);
    }

    public function test_edit_window_expired(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();
        $message->update(['created_at' => now()->subHours(49)]);

        Sanctum::actingAs($userA);

        $this->patchJson('/api/chat/messages/'.$message->id, [
            'body' => 'Too late',
        ])
            ->assertStatus(422)
            ->assertJsonPath('code', 'chat.edit_window_expired');
    }

    public function test_media_caption_can_be_edited(): void
    {
        Event::fake([ChatMessageUpdatedBroadcast::class]);

        [$userA, $userB, $session] = $this->activeSession();

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Media,
            'body' => 'Old caption',
            'media_ref' => 'chat/test.jpg',
            'media_kind' => MediaKind::Image,
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->patchJson('/api/chat/messages/'.$message->id, [
            'body' => 'New caption',
        ])
            ->assertOk()
            ->assertJsonPath('body', 'New caption')
            ->assertJsonPath('is_edited', true);

        $this->assertSame('chat/test.jpg', $message->fresh()->media_ref);
    }

    public function test_pre_persist_edit_applies_on_persist(): void
    {
        Event::fake([ChatMessageUpdatedBroadcast::class]);

        [$userA, $userB, $session] = $this->activeSession();
        $clientMessageId = (string) Str::uuid();

        app(ChatClientMessageIdempotencyStore::class)->markPending($session->id, $clientMessageId, $userA->id);

        Sanctum::actingAs($userA);
        $this->patchJson('/api/chat/messages/by-client', [
            'session_id' => $session->id,
            'client_message_id' => $clientMessageId,
            'body' => 'Edited before persist',
        ])
            ->assertOk()
            ->assertJsonPath('status', 'pending');

        $this->assertNotNull(
            app(ChatPendingEditStore::class)->get($session->id, $clientMessageId),
        );

        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'Original',
            clientMessageId: $clientMessageId,
        );

        $result = app(ChatOutboundPersistService::class)->persist(
            $session->id,
            $userA->id,
            $payload,
            microtime(true),
        );

        $this->assertSame('persisted', $result);

        $message = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', 'Edited before persist')
            ->first();

        $this->assertNotNull($message);
        $this->assertNotNull($message->edited_at);
        $this->assertNull(app(ChatPendingEditStore::class)->get($session->id, $clientMessageId));
    }

    public function test_fetch_edited_messages_returns_redis_log_only(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        app(ChatMessageEditService::class)->editByMessageId($userA, $message, 'Synced edit');

        $result = app(ChatMessageEditService::class)->fetchEditedSince($userB, $session, 0);

        $this->assertNotEmpty($result['edits']);
        $this->assertSame($message->id, $result['edits'][0]['message_id']);
        $this->assertSame('Synced edit', $result['edits'][0]['body']);
        $this->assertGreaterThan(0, $result['next_since']);

        $empty = app(ChatMessageEditService::class)->fetchEditedSince($userB, $session, $result['next_since']);
        $this->assertSame([], $empty['edits']);
    }

    public function test_inbox_preview_updates_when_last_message_edited(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        MemberChatInbox::query()->updateOrCreate(
            ['user_id' => $userB->id, 'session_id' => $session->id],
            [
                'product_line' => $session->product_line,
                'last_message_at' => $message->created_at,
                'last_message_id' => $message->id,
                'last_message_preview' => 'Hello',
                'unread_count' => 1,
                'partner_user_id' => $userA->id,
                'partner_display_name' => 'A',
                'partner_visibility' => \App\Enums\ProfileVisibility::Revealed,
            ],
        );

        app(ChatMessageEditService::class)->editByMessageId($userA, $message, 'Hello edited');

        $inbox = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        $this->assertStringContainsString('Hello edited', (string) $inbox->last_message_preview);
    }

    public function test_inbox_preview_updates_when_inbox_last_message_id_is_stale(): void
    {
        [$userA, $userB, $session] = $this->activeSession();

        $older = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Older',
            'created_at' => now()->subMinute(),
        ]);

        $latest = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Latest',
            'created_at' => now(),
        ]);

        // Inbox still points at the previous message (persist/sync lag).
        MemberChatInbox::query()->updateOrCreate(
            ['user_id' => $userB->id, 'session_id' => $session->id],
            [
                'product_line' => $session->product_line,
                'last_message_at' => $older->created_at,
                'last_message_id' => $older->id,
                'last_message_preview' => 'Older',
                'unread_count' => 1,
                'partner_user_id' => $userA->id,
                'partner_display_name' => 'A',
                'partner_visibility' => \App\Enums\ProfileVisibility::Revealed,
            ],
        );

        app(ChatMessageEditService::class)->editByMessageId($userA, $latest, 'Latest edited');

        $inbox = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        $this->assertSame($latest->id, $inbox->last_message_id);
        $this->assertStringContainsString('Latest edited', (string) $inbox->last_message_preview);
    }

    public function test_inbox_preview_unchanged_when_non_last_message_edited(): void
    {
        [$userA, $userB, $session] = $this->activeSession();

        $older = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Older',
            'created_at' => now()->subMinute(),
        ]);

        $latest = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Latest',
            'created_at' => now(),
        ]);

        MemberChatInbox::query()->updateOrCreate(
            ['user_id' => $userB->id, 'session_id' => $session->id],
            [
                'product_line' => $session->product_line,
                'last_message_at' => $latest->created_at,
                'last_message_id' => $latest->id,
                'last_message_preview' => 'Latest',
                'unread_count' => 1,
                'partner_user_id' => $userA->id,
                'partner_display_name' => 'A',
                'partner_visibility' => \App\Enums\ProfileVisibility::Revealed,
            ],
        );

        app(ChatMessageEditService::class)->editByMessageId($userA, $older, 'Older edited');

        $inbox = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->firstOrFail();

        $this->assertSame($latest->id, $inbox->last_message_id);
        $this->assertSame('Latest', $inbox->last_message_preview);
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

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Hello',
            'created_at' => now(),
        ]);

        return [$userA, $userB, $session, $message];
    }
}
