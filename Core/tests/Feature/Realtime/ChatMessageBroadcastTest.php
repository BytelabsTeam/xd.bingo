<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Events\Realtime\ChatMessageBroadcast;
use App\Events\Realtime\MemberNotificationBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Integration\IntegrationEventDispatcher;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

class ChatMessageBroadcastTest extends RealtimeBroadcastTestCase
{
    public function test_dispatch_chat_message_broadcasts_notification_and_session_message(): void
    {
        Event::fake([
            MemberNotificationBroadcast::class,
            ChatMessageBroadcast::class,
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
            'body' => 'hello websocket',
            'created_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($recipient, $message);

        Event::assertDispatched(MemberNotificationBroadcast::class);
        Event::assertDispatched(ChatMessageBroadcast::class, function (ChatMessageBroadcast $event) use ($session, $message): bool {
            return $event->session->id === $session->id
                && $event->message->id === $message->id
                && $event->broadcastWith()['realtime_payload_version'] === 2;
        });
    }
}
