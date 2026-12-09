<?php

namespace Tests\Unit;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Services\MiniApp\Referral\ReferralPreparedShareService;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

class ReferralPreparedShareServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    #[Test]
    public function it_prepares_a_telegram_inline_message_with_invite_link(): void
    {
        config([
            'telegram.bot_token' => '123456:TEST',
            'telegram.bot_username' => 'XD_AppBot',
            'telegram.miniapp_short_name' => 'miniapp',
        ]);

        $shareUrl = 'https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123';

        $telegram = Mockery::mock(TelegramApiClientInterface::class);
        $telegram->shouldReceive('request')
            ->once()
            ->withArgs(function (string $method, array $params) use ($shareUrl): bool {
                if ($method !== 'savePreparedInlineMessage') {
                    return false;
                }
                if ((int) ($params['user_id'] ?? 0) !== 12345) {
                    return false;
                }
                if (($params['allow_user_chats'] ?? false) !== true) {
                    return false;
                }

                $result = $params['result'] ?? null;
                if (! is_array($result) || ($result['type'] ?? null) !== 'article') {
                    return false;
                }

                $text = (string) ($result['input_message_content']['message_text'] ?? '');
                $buttonUrl = (string) ($result['reply_markup']['inline_keyboard'][0][0]['url'] ?? '');

                return str_contains($text, 'سلام دوست خوبم')
                    && str_contains($text, 'یه جای قشنگ پیدا کردم به اسم XD')
                    && str_contains($text, $shareUrl)
                    && $buttonUrl === $shareUrl;
            })
            ->andReturn([
                'id' => 'prepared-msg-1',
                'expiration_date' => 1_900_000_000,
            ]);

        $service = new ReferralPreparedShareService($telegram);
        $prepared = $service->prepare('12345', $shareUrl, 'ABC123');

        $this->assertSame('prepared-msg-1', $prepared['id']);
        $this->assertSame(1_900_000_000, $prepared['expiration_date']);
        $this->assertStringContainsString('ref_ABC123', $prepared['share_url']);
    }

    #[Test]
    public function it_fails_when_telegram_returns_no_id(): void
    {
        config(['telegram.bot_token' => '123456:TEST']);

        $telegram = Mockery::mock(TelegramApiClientInterface::class);
        $telegram->shouldReceive('request')->andReturn([]);

        $this->expectException(RuntimeException::class);

        (new ReferralPreparedShareService($telegram))->prepare(
            '12345',
            'https://t.me/XD_AppBot/miniapp?startapp=ref_ABC123',
            'ABC123',
        );
    }

    #[Test]
    public function it_fails_when_share_url_is_missing(): void
    {
        config(['telegram.bot_token' => '123456:TEST']);

        $telegram = Mockery::mock(TelegramApiClientInterface::class);
        $telegram->shouldNotReceive('request');

        $this->expectException(RuntimeException::class);

        (new ReferralPreparedShareService($telegram))->prepare('12345', '', '');
    }
}
