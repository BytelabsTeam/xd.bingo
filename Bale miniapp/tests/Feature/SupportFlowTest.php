<?php

namespace Tests\Feature;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\Services\MiniApp\MiniAppTokenService;
use App\Services\Support\CacheSupportTicketStore;
use App\Services\Support\SupportTicketService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

/**
 * End-to-end support desk: Mini App hand-off → user ticket → admin reply, all
 * driven through the real orchestrator and HTTP route with an in-memory bot.
 */
class SupportFlowTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;

    private FakeTelegramMessenger $bot;

    private CacheSupportTicketStore $store;

    private const USER = '55';

    private const ADMIN_A = '111';

    private const ADMIN_B = '222';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        config()->set('telegram.support.admin_chat_ids', [self::ADMIN_A, self::ADMIN_B]);
        config()->set('nahsenas.core_base_url', 'https://core.test');

        $this->bot = new FakeTelegramMessenger;
        $this->app->instance(TelegramMessengerInterface::class, $this->bot);

        $this->store = $this->app->make(CacheSupportTicketStore::class);

        Http::fake(function ($request) {
            $url = $request->url();

            if (str_contains($url, '/api/support/messages')) {
                return Http::response([
                    'client_message_id' => '11111111-1111-4111-8111-111111111111',
                    'session_id' => 99,
                    'status' => 'accepted',
                ], 202);
            }

            if (str_contains($url, '/api/support/session')) {
                return Http::response(['id' => 99, 'product_line' => 'Support'], 200);
            }

            if (str_contains($url, '/api/account/me')) {
                return Http::response(['id' => 1, 'onboarding_completed' => true], 200);
            }

            return Http::response([], 200);
        });
    }

    #[Test]
    public function contact_endpoint_resolves_core_session_for_in_app_support(): void
    {
        $token = app(MiniAppTokenService::class)->issue(self::USER);

        $response = $this->withToken($token)
            ->withHeader('X-Dev-Telegram-User-Id', self::USER)
            ->postJson('/api/miniapp/stranger/support/contact');

        $response->assertOk()
            ->assertJsonPath('data.close_miniapp', true)
            ->assertJsonPath('data.session_id', null);

        $this->assertTrue($this->store->isUserAwaiting(self::USER));
    }

    #[Test]
    public function full_ticket_lifecycle_from_user_message_to_admin_reply(): void
    {
        // 1. User is awaiting and sends their message.
        $this->store->markUserAwaiting(self::USER);
        $this->processUpdate($this->telegramMessageUpdateData(1, self::USER, 'اپلیکیشن باز نمی‌شود'));

        $this->assertFalse($this->store->isUserAwaiting(self::USER));
        $this->assertGreaterThanOrEqual(2, count($this->bot->messagesTo(self::ADMIN_A)));
        $this->assertGreaterThanOrEqual(2, count($this->bot->messagesTo(self::ADMIN_B)));

        $ticketId = $this->firstTicketIdFor(self::ADMIN_A);

        // 2. Admin A taps reply.
        $this->processUpdate($this->telegramCallbackUpdateData(
            2,
            self::ADMIN_A,
            SupportTicketService::REPLY_CALLBACK_PREFIX.$ticketId,
        ));
        $this->assertSame($ticketId, $this->store->getAdminReplyingTicketId(self::ADMIN_A));

        // 3. Admin A writes the answer.
        $this->processUpdate($this->telegramMessageUpdateData(3, self::ADMIN_A, 'لطفاً برنامه را به‌روزرسانی کنید'));

        $userMessages = $this->bot->messagesTo(self::USER);
        $this->assertStringContainsString('لطفاً برنامه را به‌روزرسانی کنید', end($userMessages)['text']);
        $this->assertFalse($this->store->findTicket($ticketId)->resolved);
        $this->assertNull($this->store->getAdminReplyingTicketId(self::ADMIN_A));

        // Peer admins get a copy of the reply; original ticket messages are not edited.
        $this->assertEmpty($this->bot->edited);
        $peerNotice = $this->bot->messagesTo(self::ADMIN_B);
        $this->assertTrue(collect($peerNotice)->contains(
            fn (array $m): bool => str_contains($m['text'], 'پاسخ پشتیبانی ارسال شد'),
        ));
    }

    #[Test]
    public function second_admin_can_still_answer_after_first_reply(): void
    {
        $this->store->markUserAwaiting(self::USER);
        $this->processUpdate($this->telegramMessageUpdateData(1, self::USER, 'مشکل دارم'));
        $ticketId = $this->firstTicketIdFor(self::ADMIN_A);

        $this->store->setAdminReplying(self::ADMIN_A, $ticketId);
        $this->processUpdate($this->telegramMessageUpdateData(3, self::ADMIN_A, 'پاسخ اول'));

        $this->processUpdate($this->telegramCallbackUpdateData(
            4,
            self::ADMIN_B,
            SupportTicketService::REPLY_CALLBACK_PREFIX.$ticketId,
        ));

        $this->assertSame($ticketId, $this->store->getAdminReplyingTicketId(self::ADMIN_B));

        $this->processUpdate($this->telegramMessageUpdateData(5, self::ADMIN_B, 'پاسخ دوم'));

        $userTexts = array_column($this->bot->messagesTo(self::USER), 'text');
        $this->assertTrue(collect($userTexts)->contains(fn (string $t): bool => str_contains($t, 'پاسخ اول')));
        $this->assertTrue(collect($userTexts)->contains(fn (string $t): bool => str_contains($t, 'پاسخ دوم')));
    }

    #[Test]
    public function reply_callback_from_a_non_admin_is_ignored(): void
    {
        $this->store->markUserAwaiting(self::USER);
        $this->processUpdate($this->telegramMessageUpdateData(1, self::USER, 'مشکل دارم'));
        $ticketId = $this->firstTicketIdFor(self::ADMIN_A);

        // A random user forges the reply callback.
        $this->processUpdate($this->telegramCallbackUpdateData(
            5,
            '999',
            SupportTicketService::REPLY_CALLBACK_PREFIX.$ticketId,
        ));

        $this->assertNull($this->store->getAdminReplyingTicketId('999'));
        $this->assertFalse($this->store->findTicket($ticketId)->resolved);
    }

    #[Test]
    public function cancel_callback_clears_awaiting_state(): void
    {
        $this->store->markUserAwaiting(self::USER);

        $this->processUpdate($this->telegramCallbackUpdateData(
            2,
            self::USER,
            SupportTicketService::CANCEL_CALLBACK,
        ));

        $this->assertFalse($this->store->isUserAwaiting(self::USER));
        $this->assertNotEmpty($this->bot->edited);
    }

    #[Test]
    public function slash_command_breaks_out_of_awaiting_without_creating_a_ticket(): void
    {
        Http::fake([
            'https://core.test/*' => Http::response(['id' => 1, 'onboarding_completed' => true], 200),
            'https://api.telegram.test/*' => Http::response(['ok' => true, 'result' => ['message_id' => 1]]),
        ]);

        $this->store->markUserAwaiting(self::USER);
        $this->processUpdate($this->telegramMessageUpdateData(1, self::USER, '/start'));

        $this->assertFalse($this->store->isUserAwaiting(self::USER));
        // No ticket fanned out to admins.
        $this->assertEmpty($this->bot->messagesTo(self::ADMIN_A));
    }

    #[Test]
    public function plain_message_from_a_user_not_in_support_flow_is_untouched(): void
    {
        $this->processUpdate($this->telegramMessageUpdateData(1, self::USER, 'سلام'));

        $this->assertEmpty($this->bot->messagesTo(self::ADMIN_A));
        $this->assertEmpty($this->bot->messagesTo(self::USER));
    }

    #[Test]
    public function begin_callback_from_welcome_menu_arms_awaiting_state(): void
    {
        $this->processUpdate($this->telegramCallbackUpdateData(
            1,
            self::USER,
            SupportTicketService::BEGIN_CALLBACK,
        ));

        $this->assertTrue($this->store->isUserAwaiting(self::USER));
        $this->assertNotEmpty($this->bot->messagesTo(self::USER));
        $this->assertStringContainsString('پیام خود را', $this->bot->messagesTo(self::USER)[0]['text']);
    }

    #[Test]
    public function user_can_submit_a_photo_ticket_and_admin_can_reply_with_photo(): void
    {
        $this->store->markUserAwaiting(self::USER);
        $this->processUpdate($this->telegramMessageUpdateData(
            1,
            self::USER,
            null,
            photoFileId: 'user-photo-1',
            caption: 'اسکرین‌شات خطا',
        ));

        $adminMessage = collect($this->bot->messagesTo(self::ADMIN_A))->first(
            fn (array $m): bool => isset($m['params']['reply_markup']['inline_keyboard']),
        );
        $this->assertNotNull($adminMessage);
        $this->assertStringContainsString('Ali', $adminMessage['text']);
        $this->assertStringContainsString('@ali', $adminMessage['text']);
        $this->assertStringContainsString('فوروارد', $adminMessage['text']);

        $forwardToAdmin = collect($this->bot->sent)->first(
            fn (array $m): bool => ($m['type'] ?? null) === 'forward'
                && (string) $m['chat_id'] === self::ADMIN_A,
        );
        $this->assertNotNull($forwardToAdmin);

        $ticketId = $this->firstTicketIdFor(self::ADMIN_A);
        $this->store->setAdminReplying(self::ADMIN_A, $ticketId);

        $this->processUpdate($this->telegramMessageUpdateData(
            2,
            self::ADMIN_A,
            null,
            photoFileId: 'admin-photo-1',
            caption: 'این‌طور درستش کنید',
        ));

        $photoToUser = collect($this->bot->sent)->first(
            fn (array $m): bool => ($m['type'] ?? null) === 'photo'
                && (string) $m['chat_id'] === self::USER,
        );
        $this->assertNotNull($photoToUser);
        $this->assertSame('admin-photo-1', $photoToUser['params']['photo']);
        $this->assertStringContainsString('این‌طور درستش کنید', $photoToUser['text']);
        $this->assertFalse($this->store->findTicket($ticketId)->resolved);
    }

    private function firstTicketIdFor(string $adminId): string
    {
        foreach ($this->bot->messagesTo($adminId) as $message) {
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

        $this->fail('No ticket id found for admin '.$adminId);
    }
}
