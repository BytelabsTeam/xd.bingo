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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatSendPerformanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_send_message_uses_bounded_db_query_count(): void
    {
        Queue::fake();
        config(['broadcasting.default' => 'null']);

        $userA = User::factory()->create();
        $userB = User::factory()->create();
        
        

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $userA->id,
            'member_two_id' => $userB->id,
            'started_at' => now(),
        ]);

        $session->load(['memberOne', 'memberTwo']);
        app(ChatSessionContextCache::class)->put($session);
        app(GlobalBlockCache::class)->put($userA->id, $userB->id, false);

        Sanctum::actingAs($userA);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $clientId = '33333333-3333-3333-3333-333333333333';

        $this->assertChatMessageAccepted(
            $this->postJson('/api/chat/messages', [
                'session_id' => $session->id,
                'content_type' => MessageContentType::Text->value,
                'body' => 'perf',
                'client_message_id' => $clientId,
            ]),
            $clientId,
            $session->id,
        );

        Queue::assertPushed(PersistChatMessageJob::class);

        $queryCount = count(DB::getQueryLog());

        $this->assertLessThanOrEqual(
            10,
            $queryCount,
            'Expected at most 10 DB queries on warmed chat send hot path, got '.$queryCount,
        );
    }
}
