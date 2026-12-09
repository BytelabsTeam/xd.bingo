<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Realtime\RealtimeClientEventHandler;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Ratchet\RFC6455\Messaging\Frame;

class RealtimeClientEventFetchTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_client_fetch_inbox_replies_on_same_connection(): void
    {
        [$session, $user] = $this->activeSessionWithInbox();
        app(RealtimeConnectionRegistry::class)->bind('sock.inbox', $user->id);

        $connection = $this->fakeConnection('sock.inbox');
        $requestId = 'req-inbox-1';
        $raw = json_encode([
            'event' => 'client-fetch-inbox',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => $requestId,
                'page' => 1,
                'per_page' => 30,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('ChatInboxFetched', $frame['event']);
        $this->assertSame('private-user.'.$user->id, $frame['channel']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $this->assertCount(1, $frame['data']['data'] ?? []);
        $this->assertSame($session->id, (int) ($frame['data']['data'][0]['session_id'] ?? 0));
        $this->assertArrayHasKey('meta', $frame['data']);
    }

    public function test_client_fetch_messages_page_one(): void
    {
        [$session, $user, $message] = $this->activeSessionWithMessage();
        app(RealtimeConnectionRegistry::class)->bind('sock.msgs', $user->id);

        $connection = $this->fakeConnection('sock.msgs');
        $requestId = 'req-msgs-page';
        $raw = json_encode([
            'event' => 'client-fetch-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'page' => 1,
                'per_page' => 20,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('ChatMessagesFetched', $frame['event']);
        $this->assertSame('private-session.'.$session->id, $frame['channel']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $ids = collect($frame['data']['data'] ?? [])->pluck('id')->all();
        $this->assertContains($message->id, $ids);
    }

    public function test_client_fetch_messages_before_id(): void
    {
        [$session, $user, $older, $newer] = $this->activeSessionWithTwoMessages();
        app(RealtimeConnectionRegistry::class)->bind('sock.before', $user->id);

        $connection = $this->fakeConnection('sock.before');
        $requestId = 'req-before';
        $raw = json_encode([
            'event' => 'client-fetch-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'before_id' => $newer->id,
                'per_page' => 30,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('ChatMessagesFetched', $frame['event']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $ids = collect($frame['data']['data'] ?? [])->pluck('id')->all();
        $this->assertContains($older->id, $ids);
        $this->assertNotContains($newer->id, $ids);
        $this->assertArrayNotHasKey('meta', $frame['data']);
    }

    public function test_client_fetch_messages_after_id(): void
    {
        [$session, $user, $older, $newer] = $this->activeSessionWithTwoMessages();
        app(RealtimeConnectionRegistry::class)->bind('sock.after', $user->id);

        $connection = $this->fakeConnection('sock.after');
        $requestId = 'req-after';
        $raw = json_encode([
            'event' => 'client-fetch-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'after_id' => $older->id,
                'per_page' => 30,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $ids = collect($frame['data']['data'] ?? [])->pluck('id')->all();
        $this->assertContains($newer->id, $ids);
        $this->assertNotContains($older->id, $ids);
    }

    public function test_fetch_inbox_on_foreign_user_channel_is_ignored(): void
    {
        [$session, $user] = $this->activeSessionWithInbox();
        $other = User::factory()->create();
        
        app(RealtimeConnectionRegistry::class)->bind('sock.foreign', $other->id);

        $connection = $this->fakeConnection('sock.foreign');
        $raw = json_encode([
            'event' => 'client-fetch-inbox',
            'channel' => 'private-user.'.$user->id,
            'data' => [
                'request_id' => 'req-foreign',
                'page' => 1,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $this->assertSame([], $connection->sent);
        unset($session);
    }

    public function test_fetch_messages_without_access_sends_failed_on_user_channel(): void
    {
        [$session, $user] = $this->activeSessionWithInbox();
        $stranger = User::factory()->create();
        
        app(RealtimeConnectionRegistry::class)->bind('sock.stranger', $stranger->id);

        $connection = $this->fakeConnection('sock.stranger');
        $requestId = 'req-denied';
        $raw = json_encode([
            'event' => 'client-fetch-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'page' => 1,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('ChatFetchFailed', $frame['event']);
        $this->assertSame('private-user.'.$stranger->id, $frame['channel']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $this->assertSame('forbidden', $frame['data']['error_code'] ?? null);
        unset($user);
    }

    public function test_fetch_messages_missing_request_id_does_not_reply(): void
    {
        [$session, $user] = $this->activeSessionWithInbox();
        app(RealtimeConnectionRegistry::class)->bind('sock.noreq', $user->id);

        $connection = $this->fakeConnection('sock.noreq');
        $raw = json_encode([
            'event' => 'client-fetch-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'page' => 1,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $this->assertSame([], $connection->sent);
    }

    public function test_fetch_messages_mutual_exclusive_cursors_fail(): void
    {
        [$session, $user] = $this->activeSessionWithInbox();
        app(RealtimeConnectionRegistry::class)->bind('sock.mutex', $user->id);

        $connection = $this->fakeConnection('sock.mutex');
        $requestId = 'req-mutex';
        $raw = json_encode([
            'event' => 'client-fetch-messages',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'request_id' => $requestId,
                'after_id' => 1,
                'before_id' => 2,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw, $connection): void {
            app(RealtimeClientEventHandler::class)->handle($connection, $raw);
        });

        $frame = $this->lastSentFrame($connection);
        $this->assertSame('ChatFetchFailed', $frame['event']);
        $this->assertSame('private-session.'.$session->id, $frame['channel']);
        $this->assertSame($requestId, $frame['data']['request_id'] ?? null);
        $this->assertSame('validation_failed', $frame['data']['error_code'] ?? null);
    }

    /**
     * @return array{event: string, channel: string, data: array<string, mixed>}
     */
    private function lastSentFrame(object $connection): array
    {
        $this->assertNotEmpty($connection->sent);
        $raw = $connection->sent[array_key_last($connection->sent)];
        $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        $data = json_decode($decoded['data'], true, 512, JSON_THROW_ON_ERROR);

        return [
            'event' => $decoded['event'],
            'channel' => $decoded['channel'],
            'data' => $data,
        ];
    }

    /**
     * @return object&ReverbConnection&object{sent: list<string>}
     */
    private function fakeConnection(string $socketId): ReverbConnection
    {
        return new class($socketId) extends ReverbConnection
        {
            /** @var list<string> */
            public array $sent = [];

            public function __construct(private readonly string $socketId)
            {
                parent::__construct(new FetchFakeWebSocketConnection, new Application(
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

            public function send(string $message): void
            {
                $this->sent[] = $message;
            }

            public function control(string $type = Frame::OP_PING): void {}

            public function terminate(): void {}
        };
    }

    /**
     * @return array{0: ChatSession, 1: User}
     */
    private function activeSessionWithInbox(): array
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
            'sender_id' => $userB->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hello',
            'created_at' => now(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $userA->id,
            'session_id' => $session->id,
            'partner_user_id' => $userB->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_id' => $message->id,
            'last_message_at' => $message->created_at,
            'last_message_preview' => 'hello',
            'unread_count' => 1,
            'is_active' => true,
            'partner_visibility' => ProfileVisibility::Revealed,
        ]);

        return [$session, $userA];
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: ChatMessage}
     */
    private function activeSessionWithMessage(): array
    {
        [$session, $user] = $this->activeSessionWithInbox();
        $message = ChatMessage::query()->where('session_id', $session->id)->sole();

        return [$session, $user, $message];
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: ChatMessage, 3: ChatMessage}
     */
    private function activeSessionWithTwoMessages(): array
    {
        [$session, $user, $older] = $this->activeSessionWithMessage();

        $newer = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $user->id,
            'content_type' => MessageContentType::Text,
            'body' => 'newer',
            'created_at' => now()->addSecond(),
        ]);

        return [$session, $user, $older, $newer];
    }
}

final class FetchFakeWebSocketConnection implements WebSocketConnection
{
    public function id(): int|string
    {
        return 1;
    }

    public function send(mixed $message): void {}

    public function close(mixed $message = null): void {}
}
