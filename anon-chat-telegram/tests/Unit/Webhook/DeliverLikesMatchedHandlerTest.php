<?php

namespace Tests\Unit\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Services\Webhook\Handlers\DeliverLikesMatchedHandler;
use App\Services\Webhook\WebhookLogger;
use Illuminate\Support\Str;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class DeliverLikesMatchedHandlerTest extends TestCase
{
    public function test_sends_three_messages_with_chat_deep_link_on_third(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        $bot = new FakeTelegramMessenger;
        $handler = new DeliverLikesMatchedHandler(
            $bot,
            app(TelegramKeyboardBuilder::class),
            app(MiniAppUrlBuilder::class),
            app(WebhookLogger::class),
        );

        $handler->deliver($this->payload([
            'like_id' => 7,
            'from_user_id' => 99,
            'from_display_name' => 'سارا',
            'chat_session_id' => 55,
            'preview' => 'matched',
        ]));

        $this->assertCount(3, $bot->sent);
        $this->assertSame(BotMessages::likesMatchedEmojiParty(), $bot->sent[0]['text']);
        $this->assertSame(BotMessages::likesMatchedEmojiHearts(), $bot->sent[1]['text']);
        $this->assertSame(BotMessages::likesMatched('سارا'), $bot->sent[2]['text']);
        $this->assertArrayHasKey('reply_markup', $bot->sent[2]['params']);
        $markup = json_encode($bot->sent[2]['params']['reply_markup'], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString(BotMessages::startChatButton(), (string) $markup);
        $this->assertStringContainsString('chat-55', (string) $markup);
    }

    public function test_falls_back_open_mini_app_when_session_missing(): void
    {
        config(['telegram.miniapp_url' => 'https://example.com/miniapp/stranger-chat']);

        $bot = new FakeTelegramMessenger;
        $handler = new DeliverLikesMatchedHandler(
            $bot,
            app(TelegramKeyboardBuilder::class),
            app(MiniAppUrlBuilder::class),
            app(WebhookLogger::class),
        );

        $handler->deliver($this->payload([
            'from_display_name' => '',
        ]));

        $this->assertCount(3, $bot->sent);
        $this->assertSame(BotMessages::likesMatched(BotMessages::defaultLikeSenderName()), $bot->sent[2]['text']);
        $markup = json_encode($bot->sent[2]['params']['reply_markup'] ?? [], JSON_UNESCAPED_UNICODE);
        $this->assertStringContainsString(BotMessages::openMiniAppButton(), (string) $markup);
    }

    /** @param  array<string, mixed>  $data */
    private function payload(array $data): IntegrationWebhookPayload
    {
        return new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: MemberEventType::LikesMatched,
            platform: Platform::Telegram,
            externalUserId: '42',
            occurredAt: now()->toIso8601String(),
            data: $data,
        );
    }
}
