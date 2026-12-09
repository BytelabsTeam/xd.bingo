<?php

namespace Tests\Feature;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatFlowTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_and_list_messages_in_active_session(): void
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

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $list = $this->getJson('/api/chat/messages?session_id='.$session->id);
        $list->assertOk();
        $messages = $list->json('data') ?? $list->json();
        $this->assertNotEmpty($messages);
        $this->assertArrayNotHasKey('media_url', $messages[0]);
        $this->assertArrayNotHasKey('media_recipient_state', $messages[0]);
        $this->assertArrayHasKey('reactions', $messages[0]);
    }

    public function test_list_messages_after_id_returns_only_newer_messages(): void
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

        $first = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'First',
            'created_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userB->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Second',
            'created_at' => now()->addSecond(),
        ]);

        Sanctum::actingAs($userA);

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id.'&after_id='.$first->id);
        $response->assertOk();

        $messages = $response->json('data');
        $this->assertCount(1, $messages);
        $this->assertSame('Second', $messages[0]['body']);
    }

    public function test_list_messages_before_id_returns_older_messages(): void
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

        $first = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'First',
            'created_at' => now(),
        ]);

        $second = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userB->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Second',
            'created_at' => now()->addSecond(),
        ]);

        Sanctum::actingAs($userA);

        $response = $this->getJson('/api/chat/messages?session_id='.$session->id.'&before_id='.$second->id);
        $response->assertOk();

        $messages = $response->json('data');
        $this->assertCount(1, $messages);
        $this->assertSame('First', $messages[0]['body']);
        $this->assertSame($first->id, $messages[0]['id']);
    }
}
