<?php

namespace Tests\Feature\Support;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupportMessageMaskingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_member_cannot_see_agent_sender_id(): void
    {
        $member = User::factory()->create();
        $agent = User::factory()->create(['is_support' => true]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::Support,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => null,
            'started_at' => now(),
            'last_message_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $agent->id,
            'content_type' => 'Text',
            'body' => 'We can help',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($member);

        $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->assertJsonPath('data.0.sender_id', null)
            ->assertJsonPath('data.0.body', 'We can help');
    }

    public function test_agent_can_see_agent_sender_id(): void
    {
        $member = User::factory()->create();
        $agent = User::factory()->create(['is_support' => true]);
        $otherAgent = User::factory()->create(['is_support' => true]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::Support,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $member->id,
            'member_two_id' => null,
            'started_at' => now(),
            'last_message_at' => now(),
        ]);

        ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $otherAgent->id,
            'content_type' => 'Text',
            'body' => 'On it',
            'created_at' => now(),
        ]);

        Sanctum::actingAs($agent);

        $this->getJson('/api/chat/messages?session_id='.$session->id)
            ->assertOk()
            ->assertJsonPath('data.0.sender_id', $otherAgent->id);
    }
}
