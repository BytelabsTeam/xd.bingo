<?php

namespace Tests\Unit\Webhook;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Services\Telegram\BotMessages;
use App\Services\Webhook\Handlers\DeliverAdminLoginOtpHandler;
use App\Services\Webhook\WebhookLogger;
use Illuminate\Support\Str;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class DeliverAdminLoginOtpHandlerTest extends TestCase
{
    public function test_delivers_otp_code_to_chat(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverAdminLoginOtpHandler($bot, app(WebhookLogger::class));

        $handler->deliver($this->payload([
            'code' => '48291',
            'expires_at' => '2026-09-30T12:00:00+00:00',
        ]));

        $this->assertCount(1, $bot->sent);
        $this->assertSame('42', (string) $bot->sent[0]['chat_id']);
        $this->assertSame(
            BotMessages::adminLoginOtp('48291', '2026-09-30T12:00:00+00:00'),
            $bot->sent[0]['text'],
        );
    }

    public function test_skips_when_code_missing(): void
    {
        $bot = new FakeTelegramMessenger;
        $handler = new DeliverAdminLoginOtpHandler($bot, app(WebhookLogger::class));

        $handler->deliver($this->payload([]));

        $this->assertCount(0, $bot->sent);
    }

    public function test_supports_admin_login_otp_only(): void
    {
        $handler = new DeliverAdminLoginOtpHandler(new FakeTelegramMessenger, app(WebhookLogger::class));

        $this->assertTrue($handler->supports(MemberEventType::AdminLoginOtp));
        $this->assertFalse($handler->supports(MemberEventType::AdminMessage));
    }

    /** @param  array<string, mixed>  $data */
    private function payload(array $data): IntegrationWebhookPayload
    {
        return new IntegrationWebhookPayload(
            eventId: (string) Str::uuid(),
            eventType: MemberEventType::AdminLoginOtp,
            platform: Platform::Telegram,
            externalUserId: '42',
            occurredAt: now()->toIso8601String(),
            data: $data,
        );
    }
}
