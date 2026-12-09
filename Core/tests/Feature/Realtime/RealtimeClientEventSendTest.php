<?php

namespace Tests\Feature\Realtime;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageBroadcast;
use App\Events\Realtime\ChatMessagePersistedBroadcast;
use App\Events\Realtime\ChatMessagePersistedQueuedBroadcast;
use App\Events\Realtime\ChatMessageQueuedBroadcast;
use App\Events\Realtime\ChatMessageSentBroadcast;
use App\Events\Realtime\ChatMessageSentQueuedBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatOutboundPipeline;
use App\Services\Realtime\RealtimeConnectionRegistry;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Reverb\Contracts\Connection as ReverbConnection;
use Laravel\Reverb\Application;
use Laravel\Reverb\Contracts\WebSocketConnection;
use Ratchet\RFC6455\Messaging\Frame;
use Tests\Feature\Realtime\RealtimeBroadcastTestCase;

class RealtimeClientEventSendTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_client_send_message_whisper_persists_and_queues_broadcasts_from_reverb_scope(): void
    {
        Event::fake([
            ChatMessageQueuedBroadcast::class,
            ChatMessageSentQueuedBroadcast::class,
            ChatMessagePersistedQueuedBroadcast::class,
        ]);

        [$session, $sender] = $this->activeSession();
        $clientId = '12345678-1234-1234-1234-123456789abc';

        app(RealtimeConnectionRegistry::class)->bind('123.456', $sender->id);

        $raw = json_encode([
            'event' => 'client-send-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'content_type' => 'Text',
                'body' => 'whisper send',
                'client_message_id' => $clientId,
                'reply_to_message_id' => null,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(\App\Services\Realtime\RealtimeClientEventHandler::class)
                ->handle($this->fakeConnection('123.456'), $raw);
        });

        $message = ChatMessage::query()->where('session_id', $session->id)->sole();
        $this->assertSame('whisper send', $message->body);

        Event::assertDispatched(ChatMessageQueuedBroadcast::class, function (ChatMessageQueuedBroadcast $event) use ($clientId): bool {
            $payload = $event->broadcastWith();

            return ($payload['id'] ?? null) === null
                && ($payload['client_message_id'] ?? null) === $clientId;
        });
        Event::assertDispatched(ChatMessageSentQueuedBroadcast::class, function (ChatMessageSentQueuedBroadcast $event) use ($clientId): bool {
            $payload = $event->broadcastWith();

            return ($payload['id'] ?? null) === null
                && ($payload['client_message_id'] ?? null) === $clientId;
        });
        Event::assertDispatched(ChatMessagePersistedQueuedBroadcast::class, function (ChatMessagePersistedQueuedBroadcast $event) use ($session, $message, $clientId, $sender): bool {
            $payload = $event->payload;

            return $event->sessionId === $session->id
                && ($payload['client_message_id'] ?? null) === $clientId
                && ($payload['id'] ?? null) === $message->id
                && ($payload['body'] ?? null) === 'whisper send'
                && ($payload['content_type'] ?? null) === MessageContentType::Text->value
                && ($payload['sender_id'] ?? null) === $sender->id
                && array_key_exists('media_ref', $payload)
                && array_key_exists('media_kind', $payload)
                && ($payload['media_view_mode'] ?? null) === 'Normal'
                && array_key_exists('media_view_duration_seconds', $payload);
        });
    }

    public function test_ephemeral_queued_before_persisted_under_reverb_scope(): void
    {
        Queue::fake();

        [$session, $sender] = $this->activeSession();
        $clientId = '22345678-1234-1234-1234-123456789abc';

        app(RealtimeConnectionRegistry::class)->bind('123.457', $sender->id);

        $raw = json_encode([
            'event' => 'client-send-message',
            'channel' => 'private-session.'.$session->id,
            'data' => [
                'content_type' => 'Text',
                'body' => 'order check',
                'client_message_id' => $clientId,
                'reply_to_message_id' => null,
            ],
        ], JSON_THROW_ON_ERROR);

        ReverbClientEventScope::run(function () use ($raw): void {
            app(\App\Services\Realtime\RealtimeClientEventHandler::class)
                ->handle($this->fakeConnection('123.457'), $raw);
        });

        $order = Queue::pushed(\Illuminate\Broadcasting\BroadcastEvent::class)
            ->map(fn ($job) => $job->event::class)
            ->values()
            ->all();

        $receivedIdx = array_search(ChatMessageQueuedBroadcast::class, $order, true);
        $persistedIdx = array_search(ChatMessagePersistedQueuedBroadcast::class, $order, true);

        $this->assertNotFalse($receivedIdx, 'ChatMessageQueuedBroadcast should be enqueued');
        $this->assertNotFalse($persistedIdx, 'ChatMessagePersistedQueuedBroadcast should be enqueued');
        $this->assertLessThan(
            $persistedIdx,
            $receivedIdx,
            'Ephemeral Received must be enqueued before Persisted on core_realtime_broadcast',
        );
    }

    public function test_ws_accept_ephemeral_is_queued_before_persist_outside_reverb_scope(): void
    {
        Event::fake([
            ChatMessageBroadcast::class,
            ChatMessageSentBroadcast::class,
            ChatMessagePersistedBroadcast::class,
        ]);

        [$session, $sender] = $this->activeSession();

        $clientId = 'abcdefab-abcd-abcd-abcd-abcdefabcdef';
        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'ephemeral first',
            clientMessageId: $clientId,
        );

        $this->assertTrue(app(ChatOutboundPipeline::class)->tryAcceptOutboundMessage($sender, $session, $payload));

        Event::assertDispatched(ChatMessageBroadcast::class, function (ChatMessageBroadcast $event) use ($clientId): bool {
            $payload = $event->broadcastWith();

            return ($payload['id'] ?? null) === null
                && ($payload['client_message_id'] ?? null) === $clientId;
        });
        Event::assertDispatched(ChatMessagePersistedBroadcast::class, function (ChatMessagePersistedBroadcast $event) use ($clientId, $sender): bool {
            $payload = $event->payload;

            return ($payload['client_message_id'] ?? null) === $clientId
                && ($payload['body'] ?? null) === 'ephemeral first'
                && ($payload['content_type'] ?? null) === MessageContentType::Text->value
                && ($payload['sender_id'] ?? null) === $sender->id;
        });
    }

    private function fakeConnection(string $socketId): ReverbConnection
    {
        return new class($socketId) extends ReverbConnection
        {
            public function __construct(private readonly string $socketId)
            {
                parent::__construct(new FakeWebSocketConnection, new Application(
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
     * @return array{0: ChatSession, 1: User}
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
        ]);

        return [$session, $userA];
    }
}

final class FakeWebSocketConnection implements WebSocketConnection
{
    public function id(): int|string
    {
        return 1;
    }

    public function send(mixed $message): void {}

    public function close(mixed $message = null): void {}
}
