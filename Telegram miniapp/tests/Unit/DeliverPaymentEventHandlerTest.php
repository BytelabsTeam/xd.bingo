<?php

namespace Tests\Unit;

use App\DTO\Integration\IntegrationWebhookPayload;
use App\Enums\MemberEventType;
use App\Enums\Platform;
use App\Services\Payment\PaymentAdminNotifier;
use App\Services\Support\SupportAdminRegistry;
use App\Services\Webhook\Handlers\DeliverPaymentEventHandler;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class DeliverPaymentEventHandlerTest extends TestCase
{
    #[Test]
    public function it_notifies_user_and_admins_on_payment_completed(): void
    {
        config()->set('telegram.support.admin_chat_ids', ['111', '222']);

        $bot = new FakeTelegramMessenger;
        $handler = new DeliverPaymentEventHandler(
            $bot,
            new PaymentAdminNotifier(new SupportAdminRegistry(['111', '222']), $bot),
        );

        $handler->deliver(new IntegrationWebhookPayload(
            eventId: 'evt-1',
            eventType: MemberEventType::PaymentCompleted,
            platform: Platform::Telegram,
            externalUserId: '55',
            occurredAt: now()->toIso8601String(),
            data: [
                'payment_id' => 42,
                'status' => 'Paid',
                'amount_irr' => 150000,
                'coins' => 100,
                'gateway' => 'Mock',
                'display_name' => 'Ali',
                'telegram_chat_id' => '55',
            ],
        ));

        $userMessages = $bot->messagesTo('55');
        $this->assertNotEmpty($userMessages);
        $this->assertStringContainsString('تأیید شد', end($userMessages)['text']);
        $this->assertStringContainsString('150,000', end($userMessages)['text']);

        foreach (['111', '222'] as $adminId) {
            $adminMessages = $bot->messagesTo($adminId);
            $this->assertNotEmpty($adminMessages);
            $text = end($adminMessages)['text'];
            $this->assertStringContainsString('پرداخت موفق', $text);
            $this->assertStringContainsString('Ali', $text);
            $this->assertStringContainsString('55', $text);
            $this->assertStringContainsString('150,000', $text);
        }
    }

    #[Test]
    public function it_ignores_payment_initiated_events(): void
    {
        config()->set('telegram.support.admin_chat_ids', ['111']);

        $bot = new FakeTelegramMessenger;
        $handler = new DeliverPaymentEventHandler(
            $bot,
            new PaymentAdminNotifier(new SupportAdminRegistry(['111']), $bot),
        );

        $handler->deliver(new IntegrationWebhookPayload(
            eventId: 'evt-2',
            eventType: MemberEventType::PaymentInitiated,
            platform: Platform::Telegram,
            externalUserId: '55',
            occurredAt: now()->toIso8601String(),
            data: [
                'payment_id' => 7,
                'status' => 'Pending',
                'amount_irr' => 50000,
                'coins' => 40,
                'display_name' => 'Sara',
            ],
        ));

        $this->assertSame([], $bot->messagesTo('55'));
        $this->assertSame([], $bot->messagesTo('111'));
    }
}
