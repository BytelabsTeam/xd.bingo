<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatInboxSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_reveal_updates_inbox_visibility(): void
    {
        $userA = User::factory()->create(['display_name' => 'Revealer']);
        $userB = User::factory()->create(['display_name' => 'Partner']);
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'last_message_at' => now(),
        ]);

        $msg = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Hi',
            'created_at' => now(),
        ]);
        app(\App\Services\Chat\ChatInboxService::class)->upsertForSession($session, $msg);

        Sanctum::actingAs($userA);

        $this->postJson('/api/random-match/reveal', ['session_id' => $session->id])->assertOk();

        $row = MemberChatInbox::query()
            ->where('user_id', $userA->id)
            ->where('session_id', $session->id)
            ->first();

        $this->assertSame('Partner', $row->partner_display_name);
        $this->assertSame(ProfileVisibility::Revealed, $row->partner_visibility);
    }
}
