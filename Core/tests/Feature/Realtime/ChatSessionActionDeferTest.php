<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ProfileVisibility;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Jobs\PersistChatReadJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatMessageReadService;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

class ChatSessionActionDeferTest extends RealtimeBroadcastTestCase
{
    public function test_mark_read_queues_persist_job_when_broadcast_disabled(): void
    {
        Queue::fake();

        $a = User::factory()->create();
        $b = User::factory()->create();
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $a->id,
            'member_two_id' => $b->id,
            'started_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $a->id,
            'content_type' => MessageContentType::Text,
            'body' => 'read me',
            'created_at' => now(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $b->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'last_message_id' => $message->id,
            'unread_count' => 1,
            'partner_visibility' => ProfileVisibility::Revealed,
        ]);

        Sanctum::actingAs($b);
        app(ChatMessageReadService::class)->acceptMarkRead($b, $session, $message->id);

        Queue::assertPushed(PersistChatReadJob::class);
    }
}
