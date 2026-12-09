<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\ChatReactionEmoji;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMessageReactionTest extends TestCase
{
    use RefreshDatabase;

    public function test_set_and_remove_reaction_on_message(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);

        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => ChatReactionEmoji::ThumbsUp->value,
        ])
            ->assertOk()
            ->assertJsonPath('reactions.0.emoji', ChatReactionEmoji::ThumbsUp->value)
            ->assertJsonPath('reactions.0.count', 1)
            ->assertJsonPath('reactions.0.reacted', true);

        $this->deleteJson('/api/chat/messages/'.$message->id.'/reactions')
            ->assertOk()
            ->assertJsonPath('reactions', []);
    }

    public function test_change_reaction_emoji_for_same_user(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);

        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => ChatReactionEmoji::ThumbsUp->value,
        ])->assertOk();

        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => ChatReactionEmoji::Heart->value,
        ])
            ->assertOk()
            ->assertJsonPath('reactions.0.emoji', ChatReactionEmoji::Heart->value);

        $this->assertDatabaseCount('chat_message_reactions', 1);
    }

    public function test_reaction_on_system_message_fails(): void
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

        $system = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => 'System',
            'system_event' => 'MatchFound',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($userB);

        $this->putJson('/api/chat/messages/'.$system->id.'/reactions', [
            'emoji' => ChatReactionEmoji::ThumbsUp->value,
        ])->assertStatus(422);
    }

    public function test_non_participant_cannot_react(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs(User::factory()->create());

        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => ChatReactionEmoji::ThumbsUp->value,
        ])->assertStatus(422);
    }

    public function test_invalid_emoji_validation_fails(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);

        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => 'not-an-emoji',
        ])->assertStatus(422);
    }

    public function test_inbox_summary_updates_for_last_message_only(): void
    {
        [$userA, $userB, $session, $last] = $this->activeSessionWithMessage();

        $older = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Older',
            'created_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($userB);

        $this->putJson('/api/chat/messages/'.$older->id.'/reactions', [
            'emoji' => ChatReactionEmoji::ThumbsUp->value,
        ])->assertOk();

        $row = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertSame([], $row->last_message_reactions_summary ?? []);

        $this->putJson('/api/chat/messages/'.$last->id.'/reactions', [
            'emoji' => ChatReactionEmoji::Heart->value,
        ])->assertOk();

        $row->refresh();
        $this->assertNotEmpty($row->last_message_reactions_summary);
        $this->assertSame(ChatReactionEmoji::Heart->value, $row->last_message_reactions_summary[0]['emoji']);
    }

    public function test_new_message_clears_inbox_reaction_summary(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userB);
        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => ChatReactionEmoji::ThumbsUp->value,
        ])->assertOk();

        Sanctum::actingAs($userA);
        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Next',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $row = MemberChatInbox::query()
            ->where('user_id', $userB->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertNull($row->last_message_reactions_summary);
    }

    public function test_partner_sees_reaction_in_message_list(): void
    {
        [$userA, $userB, $session, $message] = $this->activeSessionWithMessage();

        Sanctum::actingAs($userA);

        $this->putJson('/api/chat/messages/'.$message->id.'/reactions', [
            'emoji' => ChatReactionEmoji::Heart->value,
        ])->assertOk();

        Sanctum::actingAs($userB);

        $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->assertJsonPath('data.0.reactions.0.emoji', ChatReactionEmoji::Heart->value)
            ->assertJsonPath('data.0.reactions.0.count', 1)
            ->assertJsonPath('data.0.reactions.0.reacted', false);
    }

    /**
     * @return array{0: User, 1: User, 2: ChatSession, 3: ChatMessage}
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
        ]);

        Sanctum::actingAs($userA);

        $this->postJson('/api/chat/messages', [
            'session_id' => $session->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $message = ChatMessage::query()
            ->where('session_id', $session->id)
            ->where('body', 'Hello')
            ->firstOrFail();

        return [$userA, $userB, $session, $message];
    }
}
