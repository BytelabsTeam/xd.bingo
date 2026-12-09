<?php

namespace Tests\Feature\Realtime;

use App\Enums\ChatProductLine;
use App\Enums\ChatReactionEmoji;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\ProfileVisibility;
use App\Events\Realtime\ChatInboxBroadcast;
use App\Events\Realtime\ChatReactionBroadcast;
use App\Events\Realtime\ChatReadReceiptBroadcast;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Chat\ChatMessageReactionService;
use App\Services\Chat\ChatMessageReadService;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;

class ChatReadReactionBroadcastTest extends RealtimeBroadcastTestCase
{
    public function test_mark_read_broadcasts_receipt(): void
    {
        Event::fake([ChatReadReceiptBroadcast::class, ChatInboxBroadcast::class]);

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
            'user_id' => $a->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'last_message_id' => $message->id,
            'unread_count' => 0,
            'partner_visibility' => ProfileVisibility::Revealed,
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
        app(ChatMessageReadService::class)->markRead($b, $session, $message->id);

        Event::assertDispatched(ChatReadReceiptBroadcast::class);
        Event::assertDispatched(ChatInboxBroadcast::class);
    }

    public function test_set_reaction_broadcasts_update(): void
    {
        Event::fake([ChatReactionBroadcast::class, ChatInboxBroadcast::class]);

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
            'body' => 'react',
            'created_at' => now(),
        ]);

        MemberChatInbox::query()->create([
            'user_id' => $a->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'last_message_id' => $message->id,
            'unread_count' => 0,
            'partner_visibility' => ProfileVisibility::Revealed,
        ]);
        MemberChatInbox::query()->create([
            'user_id' => $b->id,
            'session_id' => $session->id,
            'product_line' => ChatProductLine::RandomMatch,
            'last_message_at' => now(),
            'last_message_id' => $message->id,
            'unread_count' => 0,
            'partner_visibility' => ProfileVisibility::Revealed,
        ]);

        Sanctum::actingAs($b);
        app(ChatMessageReactionService::class)->setReaction($b, $message, ChatReactionEmoji::Heart);

        Event::assertDispatched(ChatReactionBroadcast::class, function (ChatReactionBroadcast $event) use ($b, $message): bool {
            return $event->payload['message_id'] === $message->id
                && $event->payload['actor_user_id'] === $b->id
                && $event->payload['action'] === 'set'
                && $event->payload['emoji'] === ChatReactionEmoji::Heart->value
                && is_array($event->payload['reactions']);
        });
        Event::assertDispatched(ChatInboxBroadcast::class);
    }
}
