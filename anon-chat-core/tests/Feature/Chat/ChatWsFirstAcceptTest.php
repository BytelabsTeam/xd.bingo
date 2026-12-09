<?php

namespace Tests\Feature\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessagePersistedBroadcast;
use App\Jobs\PersistChatMessageJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatClientMessageIdempotencyStore;
use App\Services\Chat\ChatOutboundPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatWsFirstAcceptTest extends TestCase
{
    use RefreshDatabase;

    public function test_rest_send_returns_accepted_without_message_id(): void
    {
        [$session, $sender] = $this->activeSession();

        Sanctum::actingAs($sender);

        $clientId = 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa';

        $this->assertChatMessageAccepted(
            $this->postJson('/api/chat/messages', [
                'session_id' => $session->id,
                'content_type' => MessageContentType::Text->value,
                'body' => 'async send',
                'client_message_id' => $clientId,
            ]),
            $clientId,
            $session->id,
        );

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'body' => 'async send',
        ]);
    }

    public function test_persist_job_emits_chat_message_persisted_event(): void
    {
        Event::fake([ChatMessagePersistedBroadcast::class]);

        [$session, $sender] = $this->activeSession();

        $clientId = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';
        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'persist me',
            clientMessageId: $clientId,
        );

        app(ChatOutboundPipeline::class)->acceptOutboundMessage($sender, $session, $payload);

        $message = ChatMessage::query()->where('session_id', $session->id)->sole();

        Event::assertDispatched(ChatMessagePersistedBroadcast::class, function (ChatMessagePersistedBroadcast $event) use ($session, $message, $clientId, $sender): bool {
            $payload = $event->payload;

            return $event->sessionId === $session->id
                && ($payload['client_message_id'] ?? null) === $clientId
                && ($payload['id'] ?? null) === $message->id
                && ($payload['body'] ?? null) === 'persist me'
                && ($payload['content_type'] ?? null) === MessageContentType::Text->value
                && ($payload['sender_id'] ?? null) === $sender->id;
        });
    }

    public function test_duplicate_client_message_id_does_not_double_insert(): void
    {
        Queue::fake();

        [$session, $sender] = $this->activeSession();

        $clientId = 'cccccccc-cccc-cccc-cccc-cccccccccccc';
        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'once',
            clientMessageId: $clientId,
        );

        $pipeline = app(ChatOutboundPipeline::class);
        $pipeline->acceptOutboundMessage($sender, $session, $payload);

        $job = new PersistChatMessageJob($session->id, $sender->id, $payload, microtime(true));
        $job->handle(app(\App\Services\Chat\ChatOutboundPersistService::class));

        $pipeline->acceptOutboundMessage($sender, $session, $payload);

        Queue::assertPushed(PersistChatMessageJob::class, 2);
        $this->assertSame(1, ChatMessage::query()->where('session_id', $session->id)->count());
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
