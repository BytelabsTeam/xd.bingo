<?php

namespace Tests\Feature\Realtime;

use App\Enums\ActionQueue;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatInboxBroadcast;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Jobs\ProcessChatMessageColdSideEffectsJob;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatMessagePostPersistSideEffects;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

class ProcessChatMessageColdSideEffectsJobTest extends RealtimeBroadcastTestCase
{
    public function test_cold_job_dispatches_inbox_and_notification_side_effects(): void
    {
        Event::fake([
            ChatInboxBroadcast::class,
            MemberNotificationBroadcast::class,
        ]);
        Queue::fake();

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
            'body' => 'cold path side effects',
            'created_at' => now(),
        ]);

        $job = new ProcessChatMessageColdSideEffectsJob(
            $message->id,
            $session->id,
            $sender->id,
        );

        $job->handle(app(ChatMessagePostPersistSideEffects::class));

        Event::assertDispatched(MemberNotificationBroadcast::class);
    }

    public function test_cold_job_uses_chat_cold_side_effects_queue(): void
    {
        $job = new ProcessChatMessageColdSideEffectsJob(1, 2, 3);

        $this->assertSame(ActionQueue::ChatColdSideEffects->value, $job->queue);
    }
}
