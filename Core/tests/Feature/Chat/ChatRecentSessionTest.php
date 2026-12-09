<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\ReadModels\RedisReadModelStore;
use Database\Seeders\ProductSettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatRecentSessionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ProductSettingsSeeder::class);
    }

    public function test_get_active_returns_most_recently_messaged_session(): void
    {
        $userA = User::factory()->create();
        $userB = User::factory()->create();
        $userC = User::factory()->create();
        $this->seedWallets($userA, $userB, $userC);

        $older = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($userA->id, $userB->id),
            'member_two_id' => max($userA->id, $userB->id),
            'direct_chat_pair_key' => min($userA->id, $userB->id).':'.max($userA->id, $userB->id),
            'started_at' => now()->subHour(),
            'last_message_at' => now()->subHour(),
        ]);

        $newer = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => min($userA->id, $userC->id),
            'member_two_id' => max($userA->id, $userC->id),
            'direct_chat_pair_key' => min($userA->id, $userC->id).':'.max($userA->id, $userC->id),
            'started_at' => now(),
            'last_message_at' => now(),
        ]);

        $inbox = app(\App\Services\Chat\ChatInboxService::class);
        $inbox->upsertForSession($older, ChatMessage::query()->create([
            'session_id' => $older->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'Old',
            'created_at' => now()->subHour(),
        ]));
        $inbox->upsertForSession($newer, ChatMessage::query()->create([
            'session_id' => $newer->id,
            'sender_id' => $userA->id,
            'content_type' => MessageContentType::Text,
            'body' => 'New',
            'created_at' => now(),
        ]));

        Sanctum::actingAs($userA);

        $this->getJson('/api/chat/active')
            ->assertOk()
            ->assertJsonPath('id', $newer->id);
    }

    public function test_send_message_warms_recent_session_cache(): void
    {
        $sender = User::factory()->create();
        $target = User::factory()->create();
        $this->seedWallets($sender, $target);

        Sanctum::actingAs($sender);

        $response = $this->postJson('/api/direct-chat/messages', [
            'target_user_id' => $target->id,
            'content_type' => MessageContentType::Text->value,
            'body' => 'Hello',
            'client_message_id' => (string) \Illuminate\Support\Str::uuid(),
        ])->assertAccepted();

        $sessionId = (int) $response->json('session_id');
        $readModels = app(RedisReadModelStore::class);

        $this->assertSame($sessionId, $readModels->getRecentSessionId($sender->id));
    }

    private function seedWallets(User ...$users): void
    {
        foreach ($users as $user) {
            
        }
    }
}
