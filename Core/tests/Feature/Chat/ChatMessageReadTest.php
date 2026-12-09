<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMessageReadTest extends TestCase
{
    use RefreshDatabase;

    public function test_mark_read_success_and_clears_unread(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage('Hi');

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $message->id,
        ])
            ->assertOk()
            ->assertJsonPath('unread_count', 0)
            ->assertJsonPath('session_id', $session->id);

        $row = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertSame($message->id, $row->last_read_message_id);
        $this->assertSame(0, $row->unread_count);
    }

    public function test_send_increments_partner_unread_count(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->wallets($userA, $userB);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $partnerRow = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertNotNull($partnerRow);
        $this->assertSame(1, $partnerRow->unread_count);

        $senderRow = MemberChatInbox::query()
            ->where('user_id', $userA->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertSame(0, $senderRow->unread_count);
    }

    public function test_mark_read_updates_partner_last_read_message_id(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage('Read me');

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $message->id,
        ])->assertOk();

        $senderRow = MemberChatInbox::query()
            ->where('user_id', $userA->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertSame($message->id, $senderRow->partner_last_read_message_id);
    }

    public function test_mark_read_is_idempotent_with_lower_cursor(): void
    {
        [$userA, $userB, $session, $first] = $this->activeSessionWithMessage('One');

        $second = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Two',
            'created_at' => now()->addSecond(),
        ]);
        app(ChatInboxService::class)->upsertForSession($session->fresh(), $second);

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $second->id,
        ])->assertOk();

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $first->id,
        ])->assertOk();

        $row = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertSame($second->id, $row->last_read_message_id);
    }

    public function test_mark_read_wrong_session_message_fails(): void
    {
        [$userA, $userB, $session] = $this->activeSessionWithMessage('A');

        $otherSession = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => User::factory()->create()->id,
            'started_at' => now(),
        ]);

        $foreign = ChatMessage::query()->create([
            'session_id' => $otherSession->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Foreign',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $foreign->id,
        ])->assertStatus(422);
    }

    public function test_mark_read_future_message_id_fails(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage('Hi');

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $message->id + 999,
        ])->assertStatus(422);
    }

    public function test_non_participant_cannot_mark_read(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage('Hi');

        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $message->id,
        ])->assertStatus(422);
    }

    public function test_mark_read_works_on_ended_session(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->wallets($userA, $userB);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
            'ended_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Past',
            'created_at' => now(),
        ]);

        app(ChatInboxService::class)->upsertForSession($session, $message);

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $message->id,
        ])->assertOk();
    }

    public function test_list_messages_includes_read_fields(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage('Hi');

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $message->id,
        ])->assertOk();

        $list = $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->json('data.0');

        $this->assertTrue($list['is_read']);
        $this->assertArrayHasKey('reactions', $list);

        Sanctum::actingAs($userA);

        $own = $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->json('data.0');

        $this->assertSame('read', $own['read_state']);
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession, 3: ChatMessage}
     */
    private function activeSessionWithMessage(string $body): array
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $this->wallets($userA, $userB);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => $body,
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $message = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', $body)
            ->firstOrFail();

        return [$userA, $userB, $session, $message];
    }

    private function wallets(User $userA, User $userB): void
    {
        
        
    }
}
