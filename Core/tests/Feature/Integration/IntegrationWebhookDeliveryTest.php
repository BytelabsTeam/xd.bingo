<?php

namespace Tests\Feature\Integration;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\MessageContentType;
use App\Enums\Platform;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\User;
use App\Models\UserPlatform;
use App\Services\Integration\IntegrationEventDispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\TestCase;

class IntegrationWebhookDeliveryTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    public function test_chat_message_dispatches_webhook_to_active_platform_only(): void
    {
        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
            self::BALE_WEBHOOK_URL => Http::response('', 200),
        ]);

        $recipient = User::factory()->create(['active_platform' => Platform::Telegram]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-r',
            'linked_at' => now(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-r',
            'linked_at' => now(),
        ]);

        $sender = User::factory()->create();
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
            'body' => 'hello',
            'created_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($recipient, $message);

        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === self::TELEGRAM_WEBHOOK_URL
            && $request['external_user_id'] === 'tg-r'
            && $request['event_type'] === 'ChatMessageReceived'
            && $request['event_id'] !== ''
            && array_key_exists('sender_display_name', $request['data'] ?? [])
            // RandomMatch is anonymous until reveal — name must stay hidden.
            && ($request['data']['sender_display_name'] ?? 'missing') === null);
    }

    public function test_direct_chat_webhook_includes_sender_display_name(): void
    {
        Http::fake([
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $recipient = User::factory()->create(['active_platform' => Platform::Telegram]);
        UserPlatform::query()->create([
            'user_id' => $recipient->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-r',
            'linked_at' => now(),
        ]);

        $sender = User::factory()->create(['display_name' => 'سارا']);
        $session = ChatSession::query()->create([
            'product_line' => ChatProductLine::DirectChat,
            'status' => ChatSessionStatus::Active,
            'member_one_id' => $sender->id,
            'member_two_id' => $recipient->id,
            'started_at' => now(),
        ]);

        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => $sender->id,
            'content_type' => MessageContentType::Text,
            'body' => 'hello',
            'created_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchChatMessage($recipient, $message);

        Http::assertSent(fn ($request) => $request['event_type'] === 'ChatMessageReceived'
            && ($request['data']['sender_display_name'] ?? null) === 'سارا');
    }

    public function test_match_found_fans_out_to_all_messenger_platforms(): void
    {
        Http::fake([
            self::BALE_WEBHOOK_URL => Http::response('', 200),
            self::TELEGRAM_WEBHOOK_URL => Http::response('', 200),
        ]);

        $user = User::factory()->create();
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Bale,
            'external_user_id' => 'bale-fan',
            'linked_at' => now(),
        ]);
        UserPlatform::query()->create([
            'user_id' => $user->id,
            'platform' => Platform::Telegram,
            'external_user_id' => 'tg-fan',
            'linked_at' => now(),
        ]);

        app(IntegrationEventDispatcher::class)->dispatchToAllLinkedPlatforms(
            \App\Enums\MemberEventType::MatchFound,
            $user,
            ['session_id' => 1],
        );

        Http::assertSentCount(2);
    }
}
