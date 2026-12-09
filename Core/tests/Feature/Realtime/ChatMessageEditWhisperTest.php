<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageUpdatedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatClientMessageIdempotencyStore;
use App\Services\Chat\ChatPendingEditStore;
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

class ChatMessageEditWhisperTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_client_edit_message_whisper_updates_and_broadcasts(): void
    {
        Event::fake([ChatMessageUpdatedBroadcast::class]);

        [$session, $message, $sender] = $this->activeSessionWithMessage();
        app(RealtimeConnectionRegistry::class)->bind('sock.edit', $sender->id);

        $raw = json_encode([
            'event' => 'client-edit-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'message_id' => $message->id,
                'body' => 'Whisper edited',
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.edit'), $raw);
        });

        $this->assertSame('Whisper edited', $message->fresh()->body);
        $this->assertNotNull($message->fresh()->edited_at);
        Event::assertDispatched(ChatMessageUpdatedBroadcast::class);
    }

    public function test_client_edit_by_client_message_id_queues_pending(): void
    {
        [$session, , $sender] = $this->activeSessionWithMessage();
        $clientMessageId = (string) Str::uuid();
        app(ChatClientMessageIdempotencyStore::class)->markPending($session->id, $clientMessageId, $sender->id);
        app(RealtimeConnectionRegistry::class)->bind('sock.edit2', $sender->id);

        $raw = json_encode([
            'event' => 'client-edit-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'client_message_id' => $clientMessageId,
                'body' => 'Pending edit body',
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.edit2'), $raw);
        });

        $pending = app(ChatPendingEditStore::class)->get($session->id, $clientMessageId);
        $this->assertNotNull($pending);
        $this->assertSame('Pending edit body', $pending['body']);
    }

    public function test_client_fetch_edited_messages_replies_inline(): void
    {
        [$session, $message, $sender] = $this->activeSessionWithMessage();

        $rawEdit = json_encode([
            'event' => 'client-edit-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'message_id' => $message->id,
                'body' => 'Fetch me',
            ],
        ], JSON_THROW_ON_ERROR);

        app(RealtimeConnectionRegistry::class)->bind('sock.fetch-edit', $sender->id);

        ReverbClientEventScope::run(function () use ($rawEdit): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.fetch-edit'), $rawEdit);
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
            'event' => 'client-fetch-edited-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'since' => 0,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($rawFetch): void {
            app(RealtimeClientEventHandler::class)->handle($this->fakeConnection('sock.fetch-edit'), $rawFetch);
        });

        $this->assertSame('ChatMessagesEditedFetched', $captured['event'] ?? null);
        $this->assertSame($requestId, $captured['payload']['request_id'] ?? null);
        $this->assertNotEmpty($captured['payload']['edits'] ?? []);
        $this->assertSame($message->id, $captured['payload']['edits'][0]['message_id']);
        $this->assertSame('Fetch me', $captured['payload']['edits'][0]['body']);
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
