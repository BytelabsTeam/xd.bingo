<?php

namespace Tests\Unit;

use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\ProfileClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Services\MiniApp\Chat\ChatPresenceStore;
use App\Services\Telegram\BotMessages;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use App\Services\Webhook\Handlers\DeliverChatMessageHandler;
use Illuminate\Support\Facades\Log;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DeliverChatMessagePendingGateTest extends TestCase
{
    #[Test]
    public function pending_accept_prompt_omits_quick_reply_and_uses_request_cta(): void
    {
        Log::shouldReceive('channel')->andReturnSelf();
        Log::shouldReceive('info')->andReturnNull();
        Log::shouldReceive('warning')->andReturnNull();

        $telegram = Mockery::mock(TelegramMessengerInterface::class);
        $keyboard = new TelegramKeyboardBuilder;
        $urls = Mockery::mock(MiniAppUrlBuilder::class);
        $urls->shouldReceive('buildProfile')->andReturn('https://app.test/profile-77');
        $urls->shouldReceive('buildChat')->andReturn('https://app.test/chat-7');

        $profile = Mockery::mock(ProfileClientInterface::class);
        $chat = Mockery::mock(ChatClientInterface::class);
        $chat->shouldReceive('chatSession')
            ->once()
            ->with('12345', 7)
            ->andReturn([
                'id' => 7,
                'direct_chat_gate' => [
                    'status' => 'pending',
                    'viewer_is_initiator' => false,
                    'can_compose' => false,
                    'show_resend_cta' => false,
                    'show_accept_prompt' => true,
                ],
            ]);

        $presence = Mockery::mock(ChatPresenceStore::class);
        $presence->shouldReceive('isViewing')->andReturn(false);

        $sent = [];
        $telegram->shouldReceive('sendMessage')
            ->twice()
            ->andReturnUsing(function (string $chatId, string $text, array $params = []) use (&$sent): array {
                $sent[] = ['chat_id' => $chatId, 'text' => $text, 'params' => $params];

                return ['message_id' => count($sent)];
            });

        $handler = new DeliverChatMessageHandler(
            $telegram,
            $keyboard,
            $urls,
            $profile,
            $chat,
            $presence,
        );

        $payload = IntegrationWebhookPayload::fromArray([
            'event_id' => '550e8400-e29b-41d4-a716-446655440000',
            'event_type' => MemberEventType::ChatMessageReceived->value,
            'platform' => 'Telegram',
            'external_user_id' => '12345',
            'occurred_at' => '2026-06-03T12:00:00+00:00',
            'data' => [
                'message_id' => 42,
                'session_id' => 7,
                'sender_id' => 77,
                'sender_display_name' => 'Sina',
                'content_type' => 'Text',
                'body' => 'Hello',
            ],
        ]);

        $handler->deliver($payload);

        $this->assertCount(2, $sent);
        $this->assertStringContainsString('Sina بهت پیام مستقیم ارسال کرده', $sent[1]['text']);
        $this->assertStringContainsString('Hello', $sent[1]['text']);
        $this->assertStringContainsString('<blockquote>', $sent[1]['text']);
        $this->assertSame('HTML', $sent[1]['params']['parse_mode'] ?? null);
        $markup = $sent[1]['params']['reply_markup'] ?? [];
        $flat = json_encode($markup, JSON_UNESCAPED_UNICODE);
        $this->assertStringNotContainsString('پاسخ دادن', $flat);
        $this->assertStringNotContainsString('cr:7:42', $flat);
        $this->assertStringContainsString(BotMessages::viewDirectChatRequestButton(), $flat);
    }
}
