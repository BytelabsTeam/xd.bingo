<?php

namespace Tests\Feature\Integration;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\IntegrationTestHelpers;
use Tests\Concerns\TelegramTestHelpers;
use Tests\TestCase;

class IntegrationTelegramInboundTest extends TestCase
{
    use IntegrationTestHelpers;
    use RefreshDatabase;
    use TelegramTestHelpers;

    #[Test]
    public function it_accepts_telegram_webhook_without_secret(): void
    {
        $this->fakeHttpDefaults();

        $this->postJson('/telegram/webhook', $this->telegramMessageUpdate(1, '1', '/start'))
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    #[Test]
    public function it_accepts_valid_private_message_and_registers_user(): void
    {
        $this->fakeHttpDefaults();

        $this->postTelegramWebhook($this->telegramMessageUpdate(1, '12345', '/start'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertCorePathCalled('/api/account/me');
        $this->assertCorePathCalled('/api/account/active-platform', 'PUT');
    }

    #[Test]
    public function it_accepts_callback_query_updates(): void
    {
        $this->fakeHttpDefaults();

        $this->postTelegramWebhook($this->telegramCallbackUpdate(2, '99', 'nav:menu'))
            ->assertOk()
            ->assertJson(['ok' => true]);
    }

    #[Test]
    #[DataProvider('ignoredTelegramUpdateProvider')]
    public function it_ignores_unsupported_telegram_update_types(array $update): void
    {
        Http::fake();

        $this->postTelegramWebhook($update)
            ->assertOk()
            ->assertJson(['ok' => true]);

        Http::assertNothingSent();
    }

    /** @return array<string, array{0: array<string, mixed>}> */
    public static function ignoredTelegramUpdateProvider(): array
    {
        return [
            'supergroup message' => [[
                'update_id' => 10,
                'message' => [
                    'message_id' => 1,
                    'from' => ['id' => 1],
                    'chat' => ['id' => -100, 'type' => 'supergroup'],
                    'text' => 'hi',
                ],
            ]],
            'channel post' => [[
                'update_id' => 11,
                'channel_post' => [
                    'message_id' => 1,
                    'chat' => ['id' => -100999, 'type' => 'channel'],
                    'text' => 'news',
                ],
            ]],
            'edited message' => [[
                'update_id' => 12,
                'edited_message' => [
                    'message_id' => 1,
                    'from' => ['id' => 99],
                    'chat' => ['id' => 99, 'type' => 'private'],
                    'text' => 'edited',
                ],
            ]],
            'inline query' => [[
                'update_id' => 13,
                'inline_query' => [
                    'id' => 'iq',
                    'from' => ['id' => 99],
                    'query' => 'q',
                    'offset' => '',
                ],
            ]],
            'my_chat_member' => [[
                'update_id' => 14,
                'my_chat_member' => [
                    'chat' => ['id' => 99, 'type' => 'private'],
                    'from' => ['id' => 99],
                    'date' => 1,
                    'old_chat_member' => ['user' => ['id' => 1], 'status' => 'member'],
                    'new_chat_member' => ['user' => ['id' => 1], 'status' => 'kicked'],
                ],
            ]],
            'message without from' => [[
                'update_id' => 15,
                'message' => [
                    'message_id' => 1,
                    'chat' => ['id' => 99, 'type' => 'private'],
                    'text' => 'orphan',
                ],
            ]],
            'group callback query' => [[
                'update_id' => 16,
                'callback_query' => [
                    'id' => 'cb',
                    'from' => ['id' => 99],
                    'message' => [
                        'message_id' => 2,
                        'chat' => ['id' => -100, 'type' => 'supergroup'],
                    ],
                    'data' => 'nav:menu',
                ],
            ]],
            'empty update' => [[]],
        ];
    }

    #[Test]
    public function it_sends_unsupported_media_message_for_photo_without_text(): void
    {
        $this->fakeHttpDefaults();

        $this->postTelegramWebhook($this->telegramPhotoUpdate(20, '501'))
            ->assertOk()
            ->assertJson(['ok' => true]);

        $this->assertTelegramApiCalled('sendMessage');
    }

    #[Test]
    public function it_skips_processing_on_duplicate_update_id(): void
    {
        $this->fakeHttpDefaults();

        $payload = $this->telegramMessageUpdate(100, '555', '/start');

        $this->postTelegramWebhook($payload)->assertOk();
        $this->postTelegramWebhook($payload)->assertOk();

        $this->assertSame(2, $this->countHttpCallsTo('core.test'));
    }
}
