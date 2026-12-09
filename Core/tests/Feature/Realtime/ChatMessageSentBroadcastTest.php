<?php

namespace Tests\Feature\Realtime;

use App\DTO\Chat\MessagePayload;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\MessageContentType as ContentType;
use App\Jobs\PersistChatMessageJob;
use App\Jobs\ProcessChatMessageColdSideEffectsJob;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatService;
use Illuminate\Support\Facades\Queue;

class ChatMessageSentBroadcastTest extends RealtimeBroadcastTestCase
{
    public function test_send_message_queues_persist_job(): void
    {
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

        $payload = new MessagePayload(
            contentType: ContentType::Text,
            body: 'hello sender echo',
            clientMessageId: '11111111-1111-1111-1111-111111111111',
        );

        app(ChatService::class)->sendMessage($sender, $session, $payload);

        Queue::assertPushed(PersistChatMessageJob::class, function (PersistChatMessageJob $job) use ($sender, $session): bool {
            return $job->senderId === $sender->id
                && $job->sessionId === $session->id
                && $job->payload->clientMessageId === '11111111-1111-1111-1111-111111111111';
        });

        Queue::assertNotPushed(ProcessChatMessageColdSideEffectsJob::class);
    }
}
