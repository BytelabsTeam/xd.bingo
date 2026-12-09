<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_message_with_valid_reply(): void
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

        $parent = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userB->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Parent',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $clientId = (string) \Illuminate\Support\Str::uuid();

        $this->assertChatMessageAccepted(
            $this->postJson('/api/chat/messages', [
                'session_id' => $session->id,
                'content_type' => MessageContentType::Text->value,
                'body' => 'Reply body',
                'reply_to_message_id' => $parent->id,
                'client_message_id' => $clientId,
            ]),
            $clientId,
            $session->id,
        );

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'body' => 'Reply body',
            'reply_to_message_id' => $parent->id,
        ]);
    }

    public function test_reply_to_other_session_is_dropped_on_persist(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $sessionA = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
        ]);

        $sessionB = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => User::factory()->create()->id,
        ]);

        $foreign = ChatMessage::query()->create([
            'session_id' => $sessionB->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Other',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->assertChatMessageAccepted(
            $this->postJson('/api/chat/messages', [
                'session_id' => $sessionA->id,
                'content_type' => MessageContentType::Text->value,
                'body' => 'Nope',
                'reply_to_message_id' => $foreign->id,
                'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
            ]),
        );

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $sessionA->id,
            'body' => 'Nope',
            'reply_to_message_id' => null,
        ]);
    }

    public function test_reply_to_system_message_is_dropped_on_persist(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
        ]);

        $system = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::System,
            'body' => 'Match found',
            'system_event' => 'MatchFound',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userA);

        $this->assertChatMessageAccepted(
            $this->postJson('/api/chat/messages', [
                'session_id' => $session->id,
                'content_type' => MessageContentType::Text->value,
                'body' => 'Nope',
                'reply_to_message_id' => $system->id,
                'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
            ]),
        );

        $this->assertDatabaseHas('chat_messages', [
            'session_id' => $session->id,
            'body' => 'Nope',
            'reply_to_message_id' => null,
        ]);
    }
}
