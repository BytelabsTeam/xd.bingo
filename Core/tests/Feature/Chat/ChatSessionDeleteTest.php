<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Events\Realtime\ChatSessionDeletedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Chat\ChatService;
use App\Services\Chat\ChatSessionDeleteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

class ChatSessionDeleteTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['broadcasting.default' => 'log']);
    }

    public function test_one_sided_delete_hides_inbox_and_history_for_actor_only(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$userA, $userB, $session, $message] = $this->sessionWithInboxAndMessage();

        $payload = app(ChatSessionDeleteService::class)->delete($userA, $session, forBoth: false);

        $this->assertFalse($payload['for_both']);
        $this->assertSame($message->id, $payload['history_cleared_before_message_id']);
        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $userA->id,
            'session_id' => $session->id,
        ]);
        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'deleted_at' => null,
        ]);
        $this->assertDatabaseHas('chat_sessions', [
            'id' => $session->id,
            'deleted_at' => null,
            'deleted_by' => null,
        ]);

        $actorIds = $this->messageIds(app(ChatService::class)->listMessages($session, $userA, 30));
        $this->assertSame([], $actorIds);

        $partnerIds = $this->messageIds(app(ChatService::class)->listMessages($session, $userB, 30));
        $this->assertContains($message->id, $partnerIds);

        Event::assertDispatched(ChatSessionDeletedBroadcast::class, function (ChatSessionDeletedBroadcast $event) use ($userA, $session): bool {
            return $event->userId === $userA->id
                && $event->payload['session_id'] === $session->id
                && $event->payload['for_both'] === false;
        });
        Event::assertDispatchedTimes(ChatSessionDeletedBroadcast::class, 1);
    }

    public function test_two_sided_delete_hides_both_inboxes_and_sets_session_flags(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$userA, $userB, $session, $message] = $this->sessionWithInboxAndMessage();

        $payload = app(ChatSessionDeleteService::class)->delete($userA, $session, forBoth: true);

        $this->assertTrue($payload['for_both']);
        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $userA->id,
            'session_id' => $session->id,
        ]);
        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $userB->id,
            'session_id' => $session->id,
        ]);
        $session->refresh();
        $this->assertNotNull($session->deleted_at);
        $this->assertSame($userA->id, $session->deleted_by);

        $this->assertCount(0, $this->messageIds(app(ChatService::class)->listMessages($session, $userA, 30)));
        $this->assertCount(0, $this->messageIds(app(ChatService::class)->listMessages($session, $userB, 30)));

        Event::assertDispatchedTimes(ChatSessionDeletedBroadcast::class, 2);
    }

    public function test_new_message_after_one_sided_delete_restores_inbox_and_hides_old_history(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$userA, $userB, $session, $oldMessage] = $this->sessionWithInboxAndMessage();
        app(ChatSessionDeleteService::class)->delete($userA, $session, forBoth: false);

        $newMessage = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userB->id,
            'content_type' => MessageContentType::Text,
            'body' => 'After delete',
            'created_at' => now()->addSecond(),
        ]);
        $session->update(['last_message_at' => $newMessage->created_at]);
        app(ChatInboxService::class)->upsertForSession($session, $newMessage, broadcast: false);

        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $userA->id,
            'session_id' => $session->id,
            'deleted_at' => null,
            'history_cleared_before_message_id' => $oldMessage->id,
        ]);

        $ids = $this->messageIds(app(ChatService::class)->listMessages($session, $userA, 30));
        $this->assertContains($newMessage->id, $ids);
        $this->assertNotContains($oldMessage->id, $ids);

        $partnerIds = $this->messageIds(app(ChatService::class)->listMessages($session, $userB, 30));
        $this->assertContains($oldMessage->id, $partnerIds);
        $this->assertContains($newMessage->id, $partnerIds);
    }

    public function test_new_message_after_two_sided_delete_restores_both_with_cutoff(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$userA, $userB, $session, $oldMessage] = $this->sessionWithInboxAndMessage();
        app(ChatSessionDeleteService::class)->delete($userA, $session, forBoth: true);

        $newMessage = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Fresh start',
            'created_at' => now()->addSecond(),
        ]);
        $session->update(['last_message_at' => $newMessage->created_at]);
        app(ChatInboxService::class)->upsertForSession($session, $newMessage, broadcast: false);

        foreach ([$userA, $userB] as $user) {
            $this->assertDatabaseHas('member_chat_inbox', [
                'user_id' => $user->id,
                'session_id' => $session->id,
                'deleted_at' => null,
                'history_cleared_before_message_id' => $oldMessage->id,
            ]);
            $ids = $this->messageIds(app(ChatService::class)->listMessages($session, $user, 30));
            $this->assertContains($newMessage->id, $ids);
            $this->assertNotContains($oldMessage->id, $ids);
        }
    }

    public function test_deleted_inbox_rows_excluded_from_list(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$userA, $userB, $session] = $this->sessionWithInboxAndMessage();
        app(ChatSessionDeleteService::class)->delete($userA, $session, forBoth: false);

        $page = app(ChatInboxService::class)->listForUser($userA, 30);
        $this->assertFalse(
            collect($page->items())->contains(fn (MemberChatInbox $row) => (int) $row->session_id === $session->id),
        );

        $partnerPage = app(ChatInboxService::class)->listForUser($userB, 30);
        $this->assertTrue(
            collect($partnerPage->items())->contains(fn (MemberChatInbox $row) => (int) $row->session_id === $session->id),
        );
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession, 3: ChatMessage}
     */
    private function sessionWithInboxAndMessage(): array
    {
        $userA = User::factory()->create(['display_name' => 'Alice']);
        $userB = User::factory()->create(['display_name' => 'Bob']);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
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

        foreach ([$userA, $userB] as $user) {
            MemberChatInbox::query()->create([
                'user_id' => $user->id,
                'session_id' => $session->id,
                'product_line' => ChatProductLine::DirectChat,
                'last_message_at' => $message->created_at,
                'last_message_id' => $message->id,
                'last_message_preview' => 'Hello',
                'partner_user_id' => $user->id === $userA->id ? $userB->id : $userA->id,
                'partner_display_name' => $user->id === $userA->id ? 'Bob' : 'Alice',
                'partner_visibility' => ProfileVisibility::Revealed,
                'is_active' => false,
                'unread_count' => 0,
            ]);
        }

        return [$userA, $userB, $session, $message];
    }

    /**
     * @return list<int>
     */
    private function messageIds(mixed $list): array
    {
        if (is_array($list) && isset($list['data'])) {
            return collect($list['data'])->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        if (is_object($list) && method_exists($list, 'resolve')) {
            $resolved = $list->resolve();
            if (isset($resolved['data'])) {
                return collect($resolved['data'])->pluck('id')->map(fn ($id) => (int) $id)->all();
            }

            return collect($resolved)->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return collect($list)->map(function ($item) {
            if (is_array($item)) {
                return (int) ($item['id'] ?? 0);
            }
            if (is_object($item) && isset($item->resource)) {
                return (int) $item->resource->id;
            }
            if (is_object($item) && isset($item->id)) {
                return (int) $item->id;
            }

            return 0;
        })->filter()->values()->all();
    }
}
