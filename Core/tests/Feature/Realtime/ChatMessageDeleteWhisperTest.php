<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageDeletedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatDeletedClientMessageTombstoneStore;
use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\RealtimeSocketResponder;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Mockery;
use Ratchet\RFC6455\Messaging\Frame;

class ChatMessageDeleteWhisperTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_client_delete_message_whisper_soft_deletes_and_broadcasts(): void
    {
        Event::fake([ChatMessageDeletedBroadcast::class]);

        [$session, $message, $sender] = $this->activeSessionWithMessage();
        app(RealtimeConnectionRegistry::class)->bind('sock.delete', $sender->id);

        $raw = json_encode([
            'event' => 'client-delete-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'message_id' => $message->id,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.delete'), $raw);
        });

        $this->assertSoftDeleted('chat_messages', ['id' => $message->id]);
        Event::assertDispatched(ChatMessageDeletedBroadcast::class, function (ChatMessageDeletedBroadcast $event) use ($session, $message, $sender): bool {
            return $event->sessionId === $session->id
                && $event->payload['message_id'] === $message->id
                && $event->payload['deleted_by_user_id'] === $sender->id;
        });
    }

    public function test_client_delete_by_client_message_id_sets_tombstone(): void
    {
        Event::fake([ChatMessageDeletedBroadcast::class]);

        [$session, , $sender] = $this->activeSessionWithMessage();
        $clientMessageId = (string) Str::uuid();
        app(RealtimeConnectionRegistry::class)->bind('sock.delete2', $sender->id);

        $raw = json_encode([
            'event' => 'client-delete-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'client_message_id' => $clientMessageId,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.delete2'), $raw);
        });

        $this->assertTrue(
            app(ChatDeletedClientMessageTombstoneStore::class)->has($session->id, $clientMessageId),
        );
        Event::assertDispatched(ChatMessageDeletedBroadcast::class);
    }

    public function test_client_fetch_deleted_messages_replies_inline(): void
    {
        [$session, $message, $sender] = $this->activeSessionWithMessage();

        $rawDelete = json_encode([
            'event' => 'client-delete-message',
            'channel' => 'private-session.'.$session->id,
            'data' => ['message_id' => $message->id],
        ], JSON_THROW_ON_ERROR);

        app(RealtimeConnectionRegistry::class)->bind('sock.fetch-del', $sender->id);

        ReverbClientEventScope::run(function () use ($rawDelete): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.fetch-del'), $rawDelete);
        });

        $captured = [];
        $responder = Mockery::mock(RealtimeSocketResponder::class);
        $responder->shouldReceive('send')
            ->once()
            ->andReturnUsing(function ($connection, string $channel, string $event, array $payload) use (&$captured): bool {
                $captured = ['event' => $event, 'payload' => $payload];

                return true;
            });
        $this->app->instance(RealtimeSocketResponder::class, $responder);

        $requestId = (string) Str::uuid();
        $rawFetch = json_encode([
            'event' => 'client-fetch-deleted-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'since' => 0,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($rawFetch): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.fetch-del'), $rawFetch);
        });

        $this->assertSame('ChatMessagesDeletedFetched', $captured['event'] ?? null);
        $this->assertSame($requestId, $captured['payload']['request_id'] ?? null);
        $this->assertNotEmpty($captured['payload']['deletions'] ?? []);
        $this->assertSame($message->id, $captured['payload']['deletions'][0]['message_id']);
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
            'last_message_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Hello',
            'created_at' => now(),
        ]);

        return [$session, $message, $userA];
    }
}
