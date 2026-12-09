<?php

namespace Tests\Feature\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessagePersistedBroadcast;
use App\Jobs\PersistChatMessageJob;
use App\Jobs\ProcessChatMessageColdSideEffectsJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatOutboundPipeline;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Realtime\RealtimeBroadcastTestCase;

class ChatWsInlinePersistTest extends RealtimeBroadcastTestCase
{
    use RefreshDatabase;

    public function test_ws_accept_persists_inline_without_queue_job(): void
    {
        Queue::fake();
        Event::fake([ChatMessagePersistedBroadcast::class]);

        [$session, $sender] = $this->activeSession();

        $clientId = 'dddddddd-dddd-dddd-dddd-dddddddddddd';
        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'ws inline accept',
            clientMessageId: $clientId,
        );

        $pipeline = app(ChatOutboundPipeline::class);
        $this->assertTrue($pipeline->tryAcceptOutboundMessage($sender, $session, $payload));

        Queue::assertNotPushed(PersistChatMessageJob::class);

        $message = ChatMessage::query()->where('session_id', $session->id)->sole();

        Event::assertDispatched(ChatMessagePersistedBroadcast::class, function (ChatMessagePersistedBroadcast $event) use ($session, $message, $clientId, $sender): bool {
            $payload = $event->payload;

            return $event->sessionId === $session->id
                && ($payload['client_message_id'] ?? null) === $clientId
                && ($payload['id'] ?? null) === $message->id
                && ($payload['body'] ?? null) === 'ws inline accept'
                && ($payload['content_type'] ?? null) === MessageContentType::Text->value
                && ($payload['sender_id'] ?? null) === $sender->id
                && ($payload['media_view_mode'] ?? null) === 'Normal';
        });

        $this->assertDatabaseHas('member_chat_inbox', [
            'session_id' => $session->id,
            'user_id' => $sender->id,
            'last_message_id' => $message->id,
        ]);
    }

    public function test_ws_accept_does_not_enqueue_cold_side_effects_job(): void
    {
        Queue::fake();

        [$session, $sender] = $this->activeSession();

        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'ws inline side effects',
            clientMessageId: 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        );

        app(ChatOutboundPipeline::class)->tryAcceptOutboundMessage($sender, $session, $payload);

        Queue::assertNotPushed(ProcessChatMessageColdSideEffectsJob::class);
    }

    public function test_rest_accept_still_queues_persist_job(): void
    {
        Queue::fake();

        [$session, $sender] = $this->activeSession();

        $clientId = 'eeeeeeee-eeee-eeee-eeee-eeeeeeeeeeee';
        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'rest queue persist',
            clientMessageId: $clientId,
        );

        app(ChatOutboundPipeline::class)->acceptOutboundMessage($sender, $session, $payload);

        Queue::assertPushed(PersistChatMessageJob::class);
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
