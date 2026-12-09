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

class ChatPinTest extends TestCase
{
    use RefreshDatabase;

    public function test_pin_and_unpin_session(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'last_message_at' => now()->subHour(),
        ]);

        $pinnedSession = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $userA->id,
            'member_two_id' => User::factory()->create()->id,
            'last_message_at' => now()->subDay(),
        ]);

        foreach ([$session, $pinnedSession] as $s) {
            $msg = ChatMessage::query()->create([
                'session_id' => $s->id,
                'sender_id' => $userA->id,
                'content_type' => MessageContentType::Text,
                'body' => 'msg',
                'created_at' => now(),
            ]);
            app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($s, $msg);
        }

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/pin")
            ->assertOk()
            ->assertJsonPath('is_pinned', true);

        $ids = collect($this->getJson('/api/chat/sessions')->json('data'))->pluck('session_id')->all();
        $this->assertSame($session->id, $ids[0]);

        $this->deleteJson("/api/chat/sessions/{$session->id}/pin")
            ->assertOk()
            ->assertJsonPath('is_pinned', false);
    }

    public function test_pin_requires_inbox_row(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $user->id,
            'member_two_id' => $other->id,
        ]);

        Sanctum::actingAs($user);

        $this->postJson("/api/chat/sessions/{$session->id}/pin")
            ->assertStatus(422);
    }

    public function test_pin_idempotent(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Ended,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'last_message_at' => now(),
        ]);

        $msg = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hi',
            'created_at' => now(),
        ]);
        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($session, $msg);

        Sanctum::actingAs($userA);

        $this->postJson("/api/chat/sessions/{$session->id}/pin")->assertOk();
        $this->postJson("/api/chat/sessions/{$session->id}/pin")->assertOk();
    }
}
