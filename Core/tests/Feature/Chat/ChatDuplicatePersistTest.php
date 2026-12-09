<?php

namespace Tests\Feature\Chat;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatClientMessageIdempotencyStore;
use App\Services\Chat\ChatOutboundPersistService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatDuplicatePersistTest extends TestCase
{
    use RefreshDatabase;

    private const CLIENT_ID = 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb';

    public function test_persist_racing_a_pending_key_does_not_insert_a_duplicate(): void
    {
        Queue::fake();
        config(['broadcasting.default' => 'null']);

        [$session, $sender] = $this->activeSession();

        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'only once',
            clientMessageId: self::CLIENT_ID,
        );

        $persist = app(ChatOutboundPersistService::class);
        $idempotency = app(ChatClientMessageIdempotencyStore::class);

        $idempotency->markPending($session->id, self::CLIENT_ID, $sender->id);
        $this->assertSame(
            'persisted',
            $persist->persist($session->id, $sender->id, $payload, microtime(true)),
        );

        // Reproduce the losing side of the race. A persist that began before the winner
        // reached markPersisted() still reads `pending`, which getMessageId() reports as
        // null, so it walks all the way down to the insert.
        $idempotency->forget($session->id, self::CLIENT_ID);
        $idempotency->markPending($session->id, self::CLIENT_ID, $sender->id);

        $this->assertSame(
            'already_persisted',
            $persist->persist($session->id, $sender->id, $payload, microtime(true)),
        );

        $this->assertSame(1, ChatMessage::query()->where('session_id', $session->id)->count());
    }

    public function test_losing_persist_adopts_the_winner_message_id(): void
    {
        Queue::fake();
        config(['broadcasting.default' => 'null']);

        [$session, $sender] = $this->activeSession();

        $payload = new MessagePayload(
            contentType: MessageContentType::Text,
            body: 'adopt the winner',
            clientMessageId: self::CLIENT_ID,
        );

        $persist = app(ChatOutboundPersistService::class);
        $idempotency = app(ChatClientMessageIdempotencyStore::class);

        $idempotency->markPending($session->id, self::CLIENT_ID, $sender->id);
        $persist->persist($session->id, $sender->id, $payload, microtime(true));

        $winnerId = ChatMessage::query()->where('session_id', $session->id)->sole()->id;

        $idempotency->forget($session->id, self::CLIENT_ID);
        $idempotency->markPending($session->id, self::CLIENT_ID, $sender->id);
        $persist->persist($session->id, $sender->id, $payload, microtime(true));

        // The sender is still waiting to learn its id, so the loser must resolve the key
        // to the winner rather than leaving it stuck on `pending`.
        $this->assertSame($winnerId, $idempotency->getMessageId($session->id, self::CLIENT_ID));
    }

    public function test_duplicate_client_id_is_rejected_at_the_database(): void
    {
        [$session, $sender] = $this->activeSession();

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'client_message_id' => self::CLIENT_ID,
            'content_type' => MessageContentType::Text,
            'body' => 'first',
            'created_at' => now(),
        ]);

        $this->expectException(\Illuminate\Database\UniqueConstraintViolationException::class);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'client_message_id' => self::CLIENT_ID,
            'content_type' => MessageContentType::Text,
            'body' => 'second',
            'created_at' => now(),
        ]);
    }

    public function test_messages_without_a_client_id_are_exempt_from_the_unique_index(): void
    {
        [$session, $sender] = $this->activeSession();

        foreach (['system one', 'system two'] as $body) {
            ChatMessage::query()->create([
                'session_id' => $session->id,
                'sender_id' => $sender->id,
                'content_type' => MessageContentType::Text,
                'body' => $body,
                'created_at' => now(),
            ]);
        }

        $this->assertSame(2, ChatMessage::query()->where('session_id', $session->id)->count());
    }

    public function test_list_exposes_client_message_id_to_both_participants(): void
    {
        [$session, $sender, $recipient] = $this->activeSession();

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'client_message_id' => self::CLIENT_ID,
            'content_type' => MessageContentType::Text,
            'body' => 'bind me',
            'created_at' => now(),
        ]);

        foreach ([$sender, $recipient] as $viewer) {
            Sanctum::actingAs($viewer);

            $this->getJson('/api/chat/messages?session_id='.$session->id)
                ->assertOk()
                ->assertJsonPath('data.0.client_message_id', self::CLIENT_ID);
        }
    }

    public function test_list_omits_client_message_id_when_none_was_stored(): void
    {
        [$session, $sender] = $this->activeSession();

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'pre-5.7.0 history',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($sender);

        $row = $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->json('data.0');

        $this->assertArrayNotHasKey('client_message_id', $row);
    }

    /**
     * @return array{0: ChatSession, 1: User, 2: User}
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

        return [$session, $userA, $userB];
    }
}
