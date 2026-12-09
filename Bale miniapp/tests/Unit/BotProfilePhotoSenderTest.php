<?php

namespace Tests\Unit;

use App\Contracts\Telegram\TelegramApiClientInterface;
use App\Services\BotProduct\BotProfilePhotoSender;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class BotProfilePhotoSenderTest extends TestCase
{
    #[Test]
    public function it_downloads_from_core_and_multipart_uploads(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://core.internal:8093',
            'nahsenas.core_asset_url' => 'https://cdn.example',
            'telegram.bot_token' => 'TEST_TOKEN',
            'telegram.api_base_url' => 'https://api.telegram.org',
        ]);

        $jpeg = "\xFF\xD8\xFF\xE0".str_repeat('x', 64);

        Http::fake([
            'http://core.internal:8093/storage/avatars/sara.jpg' => Http::response($jpeg, 200, [
                'Content-Type' => 'image/jpeg',
            ]),
        ]);

        $api = $this->createMock(TelegramApiClientInterface::class);
        $api->expects($this->once())
            ->method('requestMultipart')
            ->with(
                'sendPhoto',
                $this->callback(function (array $params): bool {
                    return ($params['chat_id'] ?? null) === '103063134'
                        && ($params['caption'] ?? null) === 'سارا'
                        && isset($params['reply_markup']);
                }),
                $this->callback(function (array $files) use ($jpeg): bool {
                    return ($files['photo']['contents'] ?? null) === $jpeg
                        && ($files['photo']['filename'] ?? null) === 'avatar.jpg';
                }),
            )
            ->willReturn(['message_id' => 1]);

        $sender = new BotProfilePhotoSender($api, new FakeTelegramMessenger);

        $ok = $sender->send('103063134', [
            'avatar_url' => 'https://cdn.example/storage/avatars/sara.jpg',
        ], [
            'caption' => 'سارا',
            'parse_mode' => 'HTML',
            'reply_markup' => ['inline_keyboard' => []],
        ]);

        $this->assertNotNull($ok);
    }

    #[Test]
    public function candidate_urls_expand_relative_paths_against_core_base(): void
    {
        config([
            'nahsenas.core_base_url' => 'http://core.internal:8093',
            'nahsenas.core_asset_url' => 'https://cdn.example',
        ]);

        $sender = new BotProfilePhotoSender(
            $this->createMock(TelegramApiClientInterface::class),
            new FakeTelegramMessenger,
        );

        $urls = $sender->candidateUrls([
            'avatar_path' => 'avatars/sara.jpg',
        ]);

        $this->assertContains('http://core.internal:8093/storage/avatars/sara.jpg', $urls);
        $this->assertContains('https://cdn.example/storage/avatars/sara.jpg', $urls);
    }
}
