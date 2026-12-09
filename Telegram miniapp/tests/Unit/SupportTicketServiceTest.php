<?php

namespace Tests\Unit;

use App\Contracts\Core\AdminStatsClientInterface;
use App\Contracts\Core\ChatClientInterface;
use App\Contracts\Core\SupportClientInterface;
use App\Services\Support\CacheSupportTicketStore;
use App\Services\Support\SupportAdminRegistry;
use App\Services\Support\SupportAgentRegistry;
use App\Services\Support\SupportMemberSnapshotLoader;
use App\Services\Support\SupportTicketService;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class SupportTicketServiceTest extends TestCase
{
    use IntegrationTestHelpers;

    private FakeTelegramMessenger $messenger;

    private CacheSupportTicketStore $store;

    private SupportTicketService $service;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();

        $this->messenger = new FakeTelegramMessenger;
        $this->store = new CacheSupportTicketStore(Cache::store());
        $keyboard = new TelegramKeyboardBuilder;
        $miniAppUrls = new MiniAppUrlBuilder;

        $support = $this->createMock(SupportClientInterface::class);
        $support->method('resolveSession')->willReturn(['id' => 0]);
        $support->method('sendMessage')->willReturn(['id' => 1]);

        $chat = $this->createMock(ChatClientInterface::class);
        $adminApi = $this->createMock(AdminStatsClientInterface::class);

        $this->service = new SupportTicketService(
            $this->messenger,
            $this->store,
            new SupportAdminRegistry(['111', '222']),
            new SupportAgentRegistry([]),
            $support,
            $chat,
            $keyboard,
            new BotMenuBuilder($keyboard, $miniAppUrls),
            $this->snapshotLoader([
                'core_user_id' => 9,
                'plan_name' => 'Plus',
                'display_name' => 'Ali XD',
                'gender_label' => 'پسر',
                'age' => 25,
                'province' => 'تهران',
                'city' => 'تهران',
                'is_verified' => true,
                'onboarding_completed' => true,
            ]),
            $adminApi,
        );
    }

    /**
     * @param  array<string, mixed>  $snapshot
     */
    private function snapshotLoader(array $snapshot = []): SupportMemberSnapshotLoader
    {
        $loader = $this->createMock(SupportMemberSnapshotLoader::class);
        $loader->method('load')->willReturn(array_merge([
            'core_user_id' => null,
            'plan_name' => null,
            'display_name' => null,
            'gender_label' => null,
            'age' => null,
            'province' => null,
            'city' => null,
            'is_verified' => null,
            'onboarding_completed' => null,
        ], $snapshot));

        return $loader;
    }

    #[Test]
    public function begin_ticket_marks_user_awaiting_and_prompts_with_cancel_button(): void
    {
        $this->service->beginTicket('55');

        $this->assertTrue($this->store->isUserAwaiting('55'));

        $prompt = $this->messenger->lastSent();
        $this->assertSame('55', $prompt['chat_id']);
        $this->assertStringContainsString('پیام خود را', $prompt['text']);

        $button = $prompt['params']['reply_markup']['inline_keyboard'][0][0];
        $this->assertSame(SupportTicketService::CANCEL_CALLBACK, $button['callback_data']);
    }

    #[Test]
    public function submit_user_message_fans_out_to_every_admin_with_reply_button(): void
    {
        $this->store->markUserAwaiting('55');

        $this->service->submitUserMessage(
            $this->telegramMessageUpdateData(1, '55', 'سلام مشکلی دارم'),
        );

        $this->assertFalse($this->store->isUserAwaiting('55'));

        foreach (['111', '222'] as $adminId) {
            $adminMessages = $this->messenger->messagesTo($adminId);
            $forward = collect($adminMessages)->first(fn (array $m): bool => ($m['type'] ?? null) === 'forward');
            $card = collect($adminMessages)->first(fn (array $m): bool => ($m['type'] ?? null) !== 'forward' && ($m['type'] ?? null) !== 'photo');

            $this->assertNotNull($forward);
            $this->assertNotNull($card);
            $this->assertStringContainsString('55', $card['text']);
            $this->assertStringContainsString('@ali', $card['text']);
            $this->assertStringContainsString('زبان: fa', $card['text']);
            $this->assertStringNotContainsString('سکه:', $card['text']);
            $this->assertStringNotContainsString('آنبوردینگ:', $card['text']);
            $this->assertStringContainsString('فوروارد', $card['text']);

            $keyboard = $card['params']['reply_markup']['inline_keyboard'];
            $this->assertStringContainsString('Plus', $keyboard[0][0]['text']);
            $this->assertStringContainsString('💎', $keyboard[0][0]['text']);
            $this->assertCount(1, $keyboard[0]);
            $this->assertStringContainsString('آنبوردینگ', end($keyboard)[0]['text'] === '✍️ پاسخ'
                ? $keyboard[count($keyboard) - 3][0]['text']
                : end($keyboard)[0]['text']);
            $this->assertSame('💳 پرداخت‌های ناموفق', $keyboard[count($keyboard) - 2][0]['text']);
            $this->assertSame('✍️ پاسخ', end($keyboard)[0]['text']);
            $flat = collect($keyboard)->flatten(1);
            $reply = $flat->first(fn (array $b): bool => str_starts_with((string) ($b['callback_data'] ?? ''), SupportTicketService::REPLY_CALLBACK_PREFIX));
            $this->assertNotNull($reply);
            $failPay = $flat->first(fn (array $b): bool => str_starts_with((string) ($b['callback_data'] ?? ''), SupportTicketService::FAILED_PAYMENTS_CALLBACK_PREFIX));
            $this->assertNotNull($failPay);
        }

        $confirmation = $this->messenger->messagesTo('55');
        $this->assertNotEmpty($confirmation);
        $this->assertStringContainsString('ارسال شد', end($confirmation)['text']);
    }

    #[Test]
    public function cancel_by_user_clears_awaiting_and_edits_prompt(): void
    {
        $this->store->markUserAwaiting('55');

        $this->service->cancelByUser(
            $this->telegramCallbackUpdateData(2, '55', SupportTicketService::CANCEL_CALLBACK),
        );

        $this->assertFalse($this->store->isUserAwaiting('55'));
        $this->assertNotEmpty($this->messenger->edited);
        $this->assertStringContainsString('لغو شد', $this->messenger->edited[0]['text']);
        $this->assertNotEmpty($this->messenger->answered);
    }

    #[Test]
    public function begin_admin_reply_arms_reply_state_and_prompts_admin(): void
    {
        $ticketId = $this->seedTicket('55', 'سلام');

        $this->service->beginAdminReply(
            $this->telegramCallbackUpdateData(3, '111', SupportTicketService::REPLY_CALLBACK_PREFIX.$ticketId),
            $ticketId,
        );

        $this->assertSame($ticketId, $this->store->getAdminReplyingTicketId('111'));
        $this->assertStringContainsString('پاسخ خود را', $this->messenger->messagesTo('111')[0]['text']);
    }

    #[Test]
    public function begin_admin_reply_on_missing_ticket_alerts_admin(): void
    {
        $this->service->beginAdminReply(
            $this->telegramCallbackUpdateData(3, '111', SupportTicketService::REPLY_CALLBACK_PREFIX.'nope'),
            'nope',
        );

        $this->assertNull($this->store->getAdminReplyingTicketId('111'));
        $this->assertTrue((bool) ($this->messenger->answered[0]['params']['show_alert'] ?? false));
    }

    #[Test]
    public function deliver_admin_reply_sends_to_user_and_notifies_peer_admins(): void
    {
        $ticketId = $this->seedTicket('55', 'سلام');
        $this->store->setAdminReplying('111', $ticketId);

        $this->service->deliverAdminReply(
            $this->telegramMessageUpdateData(4, '111', 'سلام، در خدمتیم'),
        );

        $userMessages = $this->messenger->messagesTo('55');
        $this->assertStringContainsString('سلام، در خدمتیم', end($userMessages)['text']);

        // Ticket stays open for more replies.
        $this->assertFalse($this->store->findTicket($ticketId)->resolved);
        $this->assertEmpty($this->messenger->edited);

        $peer = $this->messenger->messagesTo('222');
        $this->assertNotEmpty($peer);
        $this->assertStringContainsString('پاسخ پشتیبانی ارسال شد', $peer[0]['text']);
        $this->assertStringContainsString('Ali', $peer[0]['text']);
        $this->assertStringContainsString('شناسه کاربر: 55', $peer[0]['text']);
        $this->assertStringContainsString('شناسه پشتیبان: 111', $peer[0]['text']);
        $this->assertStringContainsString('سلام، در خدمتیم', $peer[0]['text']);

        $this->assertArrayNotHasKey('reply_markup', $peer[0]['params']);

        $this->assertNull($this->store->getAdminReplyingTicketId('111'));
    }

    #[Test]
    public function second_admin_can_also_reply_to_the_same_ticket(): void
    {
        $ticketId = $this->seedTicket('55', 'سلام');

        $this->store->setAdminReplying('111', $ticketId);
        $this->service->deliverAdminReply($this->telegramMessageUpdateData(4, '111', 'اولین پاسخ'));

        $this->store->setAdminReplying('222', $ticketId);
        $this->service->deliverAdminReply($this->telegramMessageUpdateData(5, '222', 'پاسخ دوم'));

        $userMessages = $this->messenger->messagesTo('55');
        $this->assertStringContainsString('اولین پاسخ', $userMessages[0]['text']);
        $this->assertStringContainsString('پاسخ دوم', end($userMessages)['text']);
        $this->assertFalse($this->store->findTicket($ticketId)->resolved);
    }

    #[Test]
    public function submit_user_message_still_fans_out_when_core_support_api_fails(): void
    {
        $support = $this->createMock(SupportClientInterface::class);
        $support->method('resolveSession')->willThrowException(new \RuntimeException('core down'));
        $support->method('sendMessage')->willThrowException(new \RuntimeException('core down'));

        $keyboard = new TelegramKeyboardBuilder;
        $miniAppUrls = new MiniAppUrlBuilder;
        $service = new SupportTicketService(
            $this->messenger,
            $this->store,
            new SupportAdminRegistry(['111']),
            new SupportAgentRegistry([]),
            $support,
            $this->createMock(ChatClientInterface::class),
            $keyboard,
            new BotMenuBuilder($keyboard, $miniAppUrls),
            $this->snapshotLoader(),
            $this->createMock(AdminStatsClientInterface::class),
        );

        $this->store->markUserAwaiting('55');
        $service->submitUserMessage($this->telegramMessageUpdateData(1, '55', 'کمک'));

        $adminMessages = $this->messenger->messagesTo('111');
        $this->assertGreaterThanOrEqual(2, count($adminMessages));
        $card = collect($adminMessages)->first(fn (array $m): bool => ($m['type'] ?? null) !== 'forward');
        $this->assertNotNull($card);
        $this->assertStringContainsString('فوروارد', $card['text']);
        $userMessages = $this->messenger->messagesTo('55');
        $this->assertStringContainsString('ارسال شد', end($userMessages)['text']);
    }

    #[Test]
    public function confirm_failed_payment_marks_paid_once_and_rejects_second_confirm(): void
    {
        $adminApi = $this->createMock(AdminStatsClientInterface::class);
        $adminApi->expects($this->once())
            ->method('markPaymentPaid')
            ->with(42)
            ->willReturn([
                'id' => 42,
                'status' => 'Paid',
                'amount_irr' => 100000,
                'coins' => 80,
            ]);

        $keyboard = new TelegramKeyboardBuilder;
        $miniAppUrls = new MiniAppUrlBuilder;
        $service = new SupportTicketService(
            $this->messenger,
            $this->store,
            new SupportAdminRegistry(['111']),
            new SupportAgentRegistry([]),
            $this->createMock(SupportClientInterface::class),
            $this->createMock(ChatClientInterface::class),
            $keyboard,
            new BotMenuBuilder($keyboard, $miniAppUrls),
            $this->snapshotLoader(),
            $adminApi,
        );

        $update = $this->telegramCallbackUpdateData(
            10,
            '111',
            SupportTicketService::CONFIRM_PAYMENT_CALLBACK_PREFIX.'42',
        );

        $service->confirmFailedPayment($update, 42);
        $service->confirmFailedPayment($update, 42);

        $adminMessages = $this->messenger->messagesTo('111');
        $this->assertCount(2, $adminMessages);
        $this->assertStringContainsString('دستی تأیید شد', $adminMessages[0]['text']);
        $this->assertStringContainsString('از قبل تأیید شده', $adminMessages[1]['text']);
    }

    #[Test]
    public function deliver_admin_reply_routes_through_core_when_agent_and_session_are_known(): void
    {
        $support = $this->createMock(\App\Contracts\Core\SupportClientInterface::class);
        $support->method('resolveSession')->willReturn(['id' => 77]);
        $support->method('sendMessage')->willReturn(['id' => 1]);

        $chat = $this->createMock(\App\Contracts\Core\ChatClientInterface::class);
        $chat->expects($this->once())
            ->method('sendChatMessage')
            ->with(
                'agent-111',
                $this->callback(fn (array $payload): bool => $payload['session_id'] === 77
                    && $payload['content_type'] === 'Text'
                    && $payload['body'] === 'پاسخ از ادمین'),
            );

        $keyboard = new TelegramKeyboardBuilder;
        $miniAppUrls = new MiniAppUrlBuilder;

        $service = new SupportTicketService(
            $this->messenger,
            $this->store,
            new SupportAdminRegistry(['111']),
            new SupportAgentRegistry(['111' => 'agent-111']),
            $support,
            $chat,
            $keyboard,
            new BotMenuBuilder($keyboard, $miniAppUrls),
            $this->snapshotLoader(),
            $this->createMock(AdminStatsClientInterface::class),
        );

        $ticket = new \App\DTO\Support\SupportTicket(
            id: 'ticket-core',
            userExternalId: '55',
            userName: 'Ali',
            message: 'سلام',
            adminText: 'ticket body',
            sessionId: 77,
        )->withAdminMessages([['chat_id' => '111', 'message_id' => 9]]);

        $this->store->putTicket($ticket);
        $this->store->setAdminReplying('111', 'ticket-core');

        $service->deliverAdminReply($this->telegramMessageUpdateData(6, '111', 'پاسخ از ادمین'));

        $this->assertFalse($this->store->findTicket('ticket-core')->resolved);
        $this->assertSame([], $this->messenger->messagesTo('55'));
    }

    private function seedTicket(string $userId, string $message): string
    {
        $this->store->markUserAwaiting($userId);
        $this->service->submitUserMessage($this->telegramMessageUpdateData(99, $userId, $message));

        // Reset the recorded calls so each test asserts only its own actions.
        $ticketId = $this->extractTicketId();
        $this->messenger->sent = [];
        $this->messenger->edited = [];
        $this->messenger->answered = [];

        return $ticketId;
    }

    private function extractTicketId(): string
    {
        foreach ($this->messenger->sent as $message) {
            $rows = $message['params']['reply_markup']['inline_keyboard'] ?? [];

            foreach ($rows as $row) {
                foreach ($row as $button) {
                    $data = (string) ($button['callback_data'] ?? '');
                    if (str_starts_with($data, SupportTicketService::REPLY_CALLBACK_PREFIX)) {
                        return substr($data, strlen(SupportTicketService::REPLY_CALLBACK_PREFIX));
                    }
                }
            }
        }

        $this->fail('No ticket id found in fanned-out admin messages.');
    }
}
