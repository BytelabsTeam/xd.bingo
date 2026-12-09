<?php

namespace Tests\Unit;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\BotProduct\BotDiscoveryFlow;
use App\Services\BotProduct\BotMemberApi;
use App\Services\BotProduct\BotProfilePhotoSender;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class BotDiscoveryProfileCardTest extends TestCase
{
    #[Test]
    public function opening_a_result_unwraps_map_public_profile_envelope(): void
    {
        config([
            'nahsenas.core_base_url' => 'https://core.example',
            'nahsenas.core_asset_url' => 'https://cdn.example',
        ]);

        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('getPublicProfile')
            ->with('103063134', 42)
            ->willReturn([
                'id' => 42,
                'display_name' => 'سارا',
                'age' => 24,
                'height' => 165,
                'gender' => 'Female',
                'city' => 'تهران',
                'province' => 'تهران',
                'bio' => 'سلام، اهل گفتگوام',
                'self_text' => 'آرام و بامزه',
                'desired_text' => 'دنبال دوست خوب',
                'avatar_url' => 'https://cdn.example/storage/avatars/sara.jpg',
                'liked' => false,
                'verification_status' => 'Verified',
            ]);

        $telegram = new FakeTelegramMessenger;

        $photos = $this->createMock(BotProfilePhotoSender::class);
        $photos->expects($this->once())
            ->method('send')
            ->willReturnCallback(function ($chatId, array $user, array $params) use ($telegram): int {
                $telegram->sendPhoto($chatId, (string) ($user['avatar_url'] ?? 'photo'), $params);

                return 1001;
            });

        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::DiscoveryBrowse->value;
        $conversation->context = [
            'bot_product' => true,
            'search_mode' => 'age',
            'search_users' => [
                [
                    'user_id' => 42,
                    'display_name' => 'سارا',
                    'age' => 24,
                ],
            ],
        ];

        $flow = new BotDiscoveryFlow(
            $api,
            new MemberResponseMapper,
            $this->createMock(ConversationRepositoryInterface::class),
            $telegram,
            new TelegramKeyboardBuilder,
            $this->createMock(BotMenuBuilder::class),
            $photos,
            new \App\Services\Telegram\MiniAppUrlBuilder,
        );

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'callback_query',
            externalUserId: '103063134',
            text: null,
            callbackQueryId: 'cq1',
            callbackData: BotDiscoveryFlow::CALLBACK_PREFIX.'o:42',
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 103063134, 'first_name' => 'Hassan'],
            chat: ['id' => 103063134, 'type' => 'private'],
        );

        $this->assertTrue($flow->handleCallback($conversation, $update));

        $this->assertNotEmpty($telegram->sent);
        $last = $telegram->sent[array_key_last($telegram->sent)];
        $text = (string) $last['text'];

        $this->assertStringContainsString('سارا', $text);
        $this->assertStringContainsString('24 سال', $text);
        $this->assertStringContainsString('165 سانتی‌متر', $text);
        $this->assertStringContainsString('تهران', $text);
        $this->assertStringContainsString('سلام، اهل گفتگوام', $text);
        $this->assertStringNotContainsString('آرام و بامزه', $text);
        $this->assertStringNotContainsString('دنبال دوست خوب', $text);
        $this->assertStringNotContainsString('ناشناس', $text);
        $this->assertSame('photo', $last['type'] ?? null);
    }

    #[Test]
    public function extract_items_reads_nested_data_items_envelope(): void
    {
        $flow = new BotDiscoveryFlow(
            $this->createMock(BotMemberApi::class),
            new MemberResponseMapper,
            $this->createMock(ConversationRepositoryInterface::class),
            new FakeTelegramMessenger,
            new TelegramKeyboardBuilder,
            $this->createMock(BotMenuBuilder::class),
            $this->createMock(BotProfilePhotoSender::class),
            new \App\Services\Telegram\MiniAppUrlBuilder,
        );

        $method = new \ReflectionMethod(BotDiscoveryFlow::class, 'extractItems');
        $method->setAccessible(true);

        $items = $method->invoke($flow, [
            'data' => [
                'items' => [
                    ['id' => 7, 'display_name' => 'Ali'],
                ],
                'charged' => 2,
            ],
        ]);

        $this->assertCount(1, $items);
        $this->assertSame('Ali', $items[0]['display_name']);
    }
}
