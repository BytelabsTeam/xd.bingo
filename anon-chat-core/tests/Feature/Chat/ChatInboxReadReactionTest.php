<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatReactionEmoji;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatInboxReadReactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_list_sessions_includes_read_and_reaction_fields(): void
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

        Sanctum::actingAs($userB);

        $row = $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.unread_count', 1)
            ->assertJsonPath('data.0.last_message_is_mine', false)
            ->json('data.0');

        $this->assertArrayHasKey('last_message_reactions_summary', $row);
        $this->assertNull($row['last_message_read_state']);

        $messageId = ChatMessage::query()->where('session_id', $session->id)->value('id');

        Sanctum::actingAs($userA);

        $senderRow = $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->json('data.0');

        $this->assertTrue($senderRow['last_message_is_mine']);
        $this->assertSame('sent', $senderRow['last_message_read_state']);

        Sanctum::actingAs($userB);

        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $messageId,
        ])->assertOk()
            ->assertJsonPath('unread_count', 0);

        Sanctum::actingAs($userB);
        $this->putJson('/api/chat/messages/'.$messageId.'/reactions', [
            'emoji' => ChatReactionEmoji::Fire->value,
        ])->assertOk();

        Sanctum::actingAs($userB);

        $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.last_message_reactions_summary.0.emoji', ChatReactionEmoji::Fire->value);

        Sanctum::actingAs($userB);
        $this->postJson('/api/chat/sessions/'.$session->id.'/read', [
            'last_read_message_id' => $messageId,
        ])->assertOk();

        Sanctum::actingAs($userA);

        $this->getJson('/api/chat/sessions')
            ->assertOk()
            ->assertJsonPath('data.0.last_message_read_state', 'read');
    }
}
