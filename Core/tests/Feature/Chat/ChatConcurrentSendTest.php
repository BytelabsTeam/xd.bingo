<?php

namespace Tests\Feature\Chat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Jobs\PersistChatMessageJob;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatSessionContextCache;
use App\Services\Safety\GlobalBlockCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatConcurrentSendTest extends TestCase
{
    use RefreshDatabase;

    public function test_alternating_sends_from_both_participants_all_succeed(): void
    {
        Queue::fake();
        config(['broadcasting.default' => 'null']);

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        $session->load(['memberOne', 'memberTwo']);
        app(ChatSessionContextCache::class)->put($session);
        app(GlobalBlockCache::class)->put($userA->id, $userB->id, false);

        for ($i = 0; $i < 30; $i++) {
            $sender = $i % 2 === 0 ? $userA : $userB;
            Sanctum::actingAs($sender);

            $this->postJson('/api/chat/messages', [
                'session_id' => $session->id,
                'content_type' => MessageContentType::Text->value,
                'body' => "burst-{$i}",
                'client_message_id' => (string) Str::uuid(),
            ])->assertAccepted();
        }

        Queue::assertPushed(PersistChatMessageJob::class, 30);
    }
}
