<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatReactionEmoji;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Events\Realtime\ChatReactionBroadcast;
use App\Jobs\PersistChatReactionJob;
use App\Models\ChatMessage;
use App\Models\ChatMessageReaction;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatMessageReactionService;
use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Ratchet\RFC6455\Messaging\Frame;

class ChatReactionWhisperTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_client_set_reaction_whisper_dispatches_broadcast(): void
    {
        Event::fake([ChatReactionBroadcast::class]);
        Queue::fake();

        [$session, $message, $reactor] = $this->activeSessionWithMessage();
        app(RealtimeConnectionRegistry::class)->bind('sock.react', $reactor->id);

        $raw = json_encode([
            'event' => 'client-set-reaction',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'message_id' => $message->id,
                'emoji' => ChatReactionEmoji::Heart->value,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.react'), $raw);
        });

        Event::assertDispatched(ChatReactionBroadcast::class, function (ChatReactionBroadcast $event) use ($session, $message, $reactor): bool {
            return $event->sessionId === $session->id
                && $event->payload['message_id'] === $message->id
                && $event->payload['actor_user_id'] === $reactor->id
                && $event->payload['action'] === 'set'
                && $event->payload['emoji'] === ChatReactionEmoji::Heart->value
                && $event->payload['reactions'] === [
                    ['emoji' => '❤️', 'count' => 1, 'reacted' => false],
                ];
        });

        Queue::assertPushed(PersistChatReactionJob::class);
    }

    public function test_accept_set_reaction_broadcasts_accurate_counts_before_persist(): void
    {
        Event::fake([ChatReactionBroadcast::class]);
        Queue::fake();

        [$session, $message, $reactor] = $this->activeSessionWithMessage();

        app(ChatMessageReactionService::class)->acceptSetReaction(
            $reactor,
            $session,
            $message,
            ChatReactionEmoji::ThumbsUp,
        );

        Event::assertDispatched(ChatReactionBroadcast::class, function (ChatReactionBroadcast $event) use ($message, $reactor): bool {
            return $event->payload['message_id'] === $message->id
                && $event->payload['actor_user_id'] === $reactor->id
                && $event->payload['action'] === 'set'
                && $event->payload['reactions'] === [
                    ['emoji' => '👍', 'count' => 1, 'reacted' => false],
                ];
        });

        Queue::assertPushed(PersistChatReactionJob::class);
        $this->assertDatabaseMissing('chat_message_reactions', [
            'message_id' => $message->id,
            'user_id' => $reactor->id,
        ]);
    }

    public function test_accept_remove_reaction_broadcasts_removed_group(): void
    {
        Event::fake([ChatReactionBroadcast::class]);
        Queue::fake();

        [$session, $message, $reactor] = $this->activeSessionWithMessage();

        ChatMessageReaction::query()->create([
            'message_id' => $message->id,
            'user_id' => $reactor->id,
            'emoji' => ChatReactionEmoji::Heart,
            'created_at' => now(),
        ]);

        app(ChatMessageReactionService::class)->acceptRemoveReaction($reactor, $session, $message);

        Event::assertDispatched(ChatReactionBroadcast::class, function (ChatReactionBroadcast $event) use ($message, $reactor): bool {
            return $event->payload['message_id'] === $message->id
                && $event->payload['actor_user_id'] === $reactor->id
                && $event->payload['action'] === 'remove'
                && $event->payload['reactions'] === [];
        });

        Queue::assertPushed(PersistChatReactionJob::class);
    }

    public function test_set_reaction_rejects_foreign_session_message(): void
    {
        Event::fake([ChatReactionBroadcast::class]);
        Queue::fake();

        [$sessionA, , $reactor] = $this->activeSessionWithMessage();

        $otherSession = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => User::factory()->create()->id,
            'member_two_id' => User::factory()->create()->id,
            'started_at' => now(),
        ]);

        $foreignMessage = ChatMessage::query()->create([
            'session_id' => $otherSession->id,
            'sender_id' => $otherSession->member_one_id,
            'content_type' => MessageContentType::Text,
            'body' => 'foreign',
            'created_at' => now(),
        ]);

        app(RealtimeConnectionRegistry::class)->bind('sock.foreign', $reactor->id);

        $raw = json_encode([
            'event' => 'client-set-reaction',
            'channel' => 'private-session.'.$sessionA->id,
            'data' => [
                'message_id' => $foreignMessage->id,
                'emoji' => ChatReactionEmoji::Heart->value,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.foreign'), $raw);
        });

        Event::assertNotDispatched(ChatReactionBroadcast::class);
        Queue::assertNothingPushed();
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
     * @return array{0: ChatSession, 1: ChatMessage, 2: User}
     */
    private function activeSessionWithMessage(): array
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

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'react me',
            'created_at' => now(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $userA->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'last_message_id' => $message->id,
            'unread_count' => 0,
            'partner_visibility' => ProfileVisibility::Revealed,
        ]);
        MemberChatInbox::query()->create([
            'user_id' => $userB->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'last_message_id' => $message->id,
            'unread_count' => 0,
            'partner_visibility' => ProfileVisibility::Revealed,
        ]);

        return [$session, $message, $userB];
    }
}
