<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\MemberNotification;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Chat\ChatMessagePostPersistSideEffects;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMuteTest extends TestCase
{
    use RefreshDatabase;

    public function test_mute_and_unmute_session(): void
    {
        [$userA, $userB, $session] = $this->seedSessionWithInbox();

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/mute")
            ->assertOk()
            ->assertJsonPath('is_muted', true);

        $this->assertNotNull(
            MemberChatInbox::query()
                ->where('user_id', $userA->id)
                ->where('session_id', $session->id)
                ->value('muted_at'),
        );

        $this->deleteJson("/api/chat/sessions/{$session->id}/mute")
            ->assertOk()
            ->assertJsonPath('is_muted', false);

        $this->assertNull(
            MemberChatInbox::query()
                ->where('user_id', $userA->id)
                ->where('session_id', $session->id)
                ->value('muted_at'),
        );
    }

    public function test_mute_is_per_user(): void
    {
        [$userA, $userB, $session] = $this->seedSessionWithInbox();

        Sanctum::actingAs($userA);
        $this->postJson("/api/chat/sessions/{$session->id}/mute")
            ->assertOk()
            ->assertJsonPath('is_muted', true);

        Sanctum::actingAs($userB);
        $inbox = $this->getJson('/api/chat/sessions')->json('data');
        $row = collect($inbox)->firstWhere('session_id', $session->id);

        $this->assertNotNull($row);
        $this->assertFalse($row['is_muted']);
    }

    public function test_mute_requires_inbox_row(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $user->id,
            'member_two_id' => $other->id,
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/chat/sessions/{$session->id}/mute")
            ->assertStatus(422);
    }

    public function test_mute_idempotent(): void
    {
        [$userA, $userB, $session] = $this->seedSessionWithInbox();

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/mute")->assertOk();
        $this->postJson("/api/chat/sessions/{$session->id}/mute")->assertOk()
            ->assertJsonPath('is_muted', true);
    }

    public function test_muted_recipient_skips_chat_message_notification(): void
    {
        Event::fake([MemberNotificationBroadcast::class]);
        Queue::fake();

        [$sender, $recipient, $session] = $this->seedSessionWithInbox();

        MemberChatInbox::query()
            ->where('user_id', $recipient->id)
            ->where('session_id', $session->id)
            ->update(['muted_at' => now()]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'should not notify',
            'created_at' => now(),
        ]);

        app(ChatMessagePostPersistSideEffects::class)->run($session, $message, $sender);

        Event::assertNotDispatched(MemberNotificationBroadcast::class);
        $this->assertSame(0, MemberNotification::query()->where('user_id', $recipient->id)->count());

        $this->assertGreaterThan(
            0,
            (int) MemberChatInbox::query()
                ->where('user_id', $recipient->id)
                ->where('session_id', $session->id)
                ->value('unread_count'),
        );
    }

    public function test_unmuted_recipient_still_receives_notification(): void
    {
        Event::fake([MemberNotificationBroadcast::class]);
        Queue::fake();

        [$sender, $recipient, $session] = $this->seedSessionWithInbox();

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'should notify',
            'created_at' => now(),
        ]);

        app(ChatMessagePostPersistSideEffects::class)->run($session, $message, $sender);

        Event::assertDispatched(MemberNotificationBroadcast::class);
        $this->assertSame(1, MemberNotification::query()->where('user_id', $recipient->id)->count());
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession}
     */
    private function seedSessionWithInbox(): array
    {
        $userA = User::factory()->create(['active_platform' => null]);
        $userB = User::factory()->create(['active_platform' => null]);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'last_message_at' => now(),
            'started_at' => now(),
        ]);

        $msg = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hi',
            'created_at' => now(),
        ]);
        app(ChatInboxService::class)->upsertForSession($session, $msg);

        return [$userA, $userB, $session];
    }
}
