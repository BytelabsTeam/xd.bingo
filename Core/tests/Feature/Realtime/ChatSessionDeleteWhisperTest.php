<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Events\Realtime\ChatSessionDeletedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Ratchet\RFC6455\Messaging\Frame;

class ChatSessionDeleteWhisperTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_client_delete_chat_one_sided_broadcasts_to_actor_only(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$session, $userA, $userB] = $this->sessionWithInbox();
        app(RealtimeConnectionRegistry::class)->bind('sock.delete-chat', $userA->id);

        $raw = json_encode([
            'event' => 'client-delete-chat',
            'channel' => 'private-user.'.$userA->id,
            'data' => [
                'session_id' => $session->id,
                'for_both' => false,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.delete-chat'), $raw);
        });

        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $userA->id,
            'session_id' => $session->id,
        ]);
        $this->assertDatabaseHas('member_chat_inbox', [
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'deleted_at' => null,
        ]);

        Event::assertDispatched(ChatSessionDeletedBroadcast::class, function (ChatSessionDeletedBroadcast $event) use ($userA, $session): bool {
            return $event->userId === $userA->id
                && $event->payload['session_id'] === $session->id
                && $event->payload['for_both'] === false;
        });
        Event::assertDispatchedTimes(ChatSessionDeletedBroadcast::class, 1);
    }

    public function test_client_delete_chat_for_both_broadcasts_to_both_users(): void
    {
        Event::fake([ChatSessionDeletedBroadcast::class]);

        [$session, $userA, $userB] = $this->sessionWithInbox();
        app(RealtimeConnectionRegistry::class)->bind('sock.delete-chat-both', $userA->id);

        $raw = json_encode([
            'event' => 'client-delete-chat',
            'channel' => 'private-user.'.$userA->id,
            'data' => [
                'session_id' => $session->id,
                'for_both' => true,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.delete-chat-both'), $raw);
        });

        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $userA->id,
            'session_id' => $session->id,
        ]);
        $this->assertSoftDeleted('member_chat_inbox', [
            'user_id' => $userB->id,
            'session_id' => $session->id,
        ]);
        $this->assertDatabaseHas('chat_sessions', [
            'id' => $session->id,
            'deleted_by' => $userA->id,
        ]);

        $dispatchedUserIds = [];
        Event::assertDispatched(ChatSessionDeletedBroadcast::class, function (ChatSessionDeletedBroadcast $event) use (&$dispatchedUserIds, $session): bool {
            $dispatchedUserIds[] = $event->userId;

            return $event->payload['session_id'] === $session->id
                && $event->payload['for_both'] === true;
        });
        Event::assertDispatchedTimes(ChatSessionDeletedBroadcast::class, 2);
        $this->assertEqualsCanonicalizing([$userA->id, $userB->id], $dispatchedUserIds);
    }

    private function fakeConnection(string $socketId): ReverbConnection
    {
        return new class($socketId) extends ReverbConnection
        {
            public function __construct(private readonly string $socketId)
            {
                $socket = new class implements WebSocketConnection
                {
                    public function id(): int|string
                    {
                        return 1;
                    }

                    public function send(mixed $message): void {}

                    public function close(mixed $message = null): void {}
                };

                parent::__construct($socket, new Application(
                    id: 'app',
                    key: 'key',
                    secret: 'secret',
                    pingInterval: 60,
                    activityTimeout: 30,
                    allowedOrigins: ['*'],
                    maxMessageSize: 10_000,
                    acceptClientEventsFrom: 'members',
                ), null);
            }

            public function identifier(): string
            {
                return $this->socketId;
            }

            public function id(): string
            {
                return $this->socketId;
            }

            public function send(string $message): void {}

            public function control(string $type = Frame::OP_PING): void {}

            public function terminate(): void {}
        };
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: User}
     */
    private function sessionWithInbox(): array
    {
        $userA = User::factory()->create(['display_name' => 'Alice']);
        $userB = User::factory()->create(['display_name' => 'Bob']);
        
        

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

        foreach ([$userA, $userB] as $user) {
            MemberChatInbox::query()->create([
                'user_id' => $user->id,
                'session_id' => $session->id,
                'product_line' => ChatProductLine::RandomMatch,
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

        return [$session, $userA, $userB];
    }
}
