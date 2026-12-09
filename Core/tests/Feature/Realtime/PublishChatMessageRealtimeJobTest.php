<?php

namespace Tests\Feature\Realtime;

use App\Enums\ActionQueue;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageBroadcast;
use App\Events\Realtime\ChatMessageSentBroadcast;
use App\Jobs\PublishChatMessageRealtimeJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Realtime\MemberRealtimeBroadcaster;

class PublishChatMessageRealtimeJobTest extends RealtimeBroadcastTestCase
{
    public function test_hot_job_publishes_chat_realtime_events(): void
    {
        $sender = User::factory()->create(['active_platform' => null]);
        $recipient = User::factory()->create(['active_platform' => null]);

        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::RandomMatch,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hot path message',
            'created_at' => now(),
        ]);

        $job = new PublishChatMessageRealtimeJob(
            $message->id,
            $session->id,
            $sender->id,
            '22222222-2222-2222-2222-222222222222',
        );

        $job->handle(
            app(MemberRealtimeBroadcaster::class),
            app(NahsenasMetrics::class),
            app(\App\Services\Chat\ChatMessageListCache::class),
            app(\App\Services\Chat\ChatInboxListCache::class),
            app(\App\Services\Chat\ChatInboxListCachePatcher::class),
        );

        $received = (new ChatMessageBroadcast($message, $session, $recipient, null))->broadcastWith();
        $sent = (new ChatMessageSentBroadcast($message, $session, $sender, null, '22222222-2222-2222-2222-222222222222'))->broadcastWith();

        $this->assertSame(2, $received['realtime_payload_version']);
        $this->assertSame([], $received['reactions']);
        $this->assertSame(2, $sent['realtime_payload_version']);
        $this->assertSame('22222222-2222-2222-2222-222222222222', $sent['client_message_id']);
    }

    public function test_hot_job_uses_realtime_broadcast_queue(): void
    {
        $job = new PublishChatMessageRealtimeJob(1, 2, 3);

        $this->assertSame(ActionQueue::RealtimeBroadcast->value, $job->queue);
    }
}
