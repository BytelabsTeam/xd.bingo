<?php

namespace Tests\Unit;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\BotProduct\BotDiscoveryFlow;
use App\Services\BotProduct\BotMemberApi;
use App\Services\BotProduct\BotProfilePhotoSender;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class BotDiscoverySearchModesTest extends TestCase
{
    #[Test]
    public function search_callback_prefix_is_stable(): void
    {
        $this->assertSame('bp:srch:', BotDiscoveryFlow::CALLBACK_PREFIX);
    }

    #[Test]
    public function male_viewer_filters_discovery_list_to_opposite_gender(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('getProfile')
            ->with('103063134')
            ->willReturn([
                'data' => [
                    'profile' => [
                        'id' => 1,
                        'display_name' => 'Hassan',
                        'gender' => 'Male',
                        'age' => 28,
                        'province_id' => 8,
                        'province' => ['id' => 8, 'name_fa' => 'تهران'],
                    ],
                ],
            ]);

        $api->expects($this->once())
            ->method('discoveryList')
            ->with('103063134', 1)
            ->willReturn([
                'items' => [
                    [
                        'id' => 42,
                        'display_name' => 'سارا',
                        'gender' => 'Female',
                        'age' => 24,
                        'province_id' => 8,
                    ],
                    [
                        // Same-gender leak from Core must be dropped client-side.
                        'id' => 99,
                        'display_name' => 'علی',
                        'gender' => 'Male',
                        'age' => 26,
                        'province_id' => 8,
                    ],
                ],
            ]);

        $api->method('getPublicProfile')->willReturn([
            'id' => 42,
            'display_name' => 'سارا',
            'gender' => 'Female',
            'age' => 24,
        ]);

        $conversations = $this->createMock(ConversationRepositoryInterface::class);
        $conversations->expects($this->atLeastOnce())
            ->method('updateState')
            ->with(
                $this->isInstanceOf(TelegramConversation::class),
                ConversationState::DiscoveryBrowse,
                $this->callback(function (ConversationContext $ctx): bool {
                    $users = $ctx->get('search_users', []);
                    if (! is_array($users) || count($users) !== 1) {
                        return false;
                    }

                    return (int) ($users[0]['user_id'] ?? 0) === 42
                        && strtolower((string) ($users[0]['gender'] ?? '')) === 'female';
                }),
            );

        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::DiscoveryBrowse->value;
        $conversation->context = ['bot_product' => true];

        $flow = $this->makeFlow($api, $conversations);

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'callback_query',
            externalUserId: '103063134',
            text: null,
            callbackQueryId: 'cq1',
            callbackData: BotDiscoveryFlow::CALLBACK_PREFIX.'m:prov',
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 103063134, 'first_name' => 'Hassan'],
            chat: ['id' => 103063134, 'type' => 'private'],
        );

        $this->assertTrue($flow->handleCallback($conversation, $update));
    }

    #[Test]
    public function missing_own_gender_blocks_search_instead_of_unfiltered_results(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('getProfile')
            ->willReturn([
                'data' => [
                    'id' => 1,
                    'display_name' => 'Hassan',
                    'age' => 28,
                    'province_id' => 8,
                ],
            ]);
        $api->expects($this->never())->method('discoveryList');

        $telegram = new FakeTelegramMessenger;
        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::DiscoveryBrowse->value;
        $conversation->context = ['bot_product' => true];

        $flow = $this->makeFlow($api, telegram: $telegram);

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'callback_query',
            externalUserId: '103063134',
            text: null,
            callbackQueryId: 'cq1',
            callbackData: BotDiscoveryFlow::CALLBACK_PREFIX.'m:age',
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 103063134, 'first_name' => 'Hassan'],
            chat: ['id' => 103063134, 'type' => 'private'],
        );

        $this->assertTrue($flow->handleCallback($conversation, $update));

        $texts = array_map(
            static fn (array $msg): string => (string) ($msg['text'] ?? ''),
            $telegram->sent,
        );
        $joined = implode("\n", $texts);
        $this->assertStringContainsString('جنسیت', $joined);
    }

    #[Test]
    public function newcomers_filter_reads_nested_user_gender(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('getProfile')
            ->willReturn([
                'profile' => [
                    'id' => 1,
                    'display_name' => 'Hassan',
                    'gender' => 'Male',
                    'age' => 28,
                ],
            ]);
        $api->expects($this->once())
            ->method('discoveryList')
            ->willReturn([
                'items' => [
                    [
                        'id' => 10,
                        'slot_type' => 'Newcomer',
                        'user' => ['id' => 10, 'display_name' => 'سارا', 'gender' => 'Female', 'age' => 22],
                    ],
                    [
                        'id' => 11,
                        'slot_type' => 'Newcomer',
                        'user' => ['id' => 11, 'display_name' => 'علی', 'gender' => 'Male', 'age' => 23],
                    ],
                ],
            ]);

        $api->method('getPublicProfile')->willReturn([
            'id' => 10,
            'display_name' => 'سارا',
            'gender' => 'Female',
            'age' => 22,
        ]);

        $conversations = $this->createMock(ConversationRepositoryInterface::class);
        $conversations->expects($this->atLeastOnce())
            ->method('updateState')
            ->with(
                $this->anything(),
                ConversationState::DiscoveryBrowse,
                $this->callback(function (ConversationContext $ctx): bool {
                    $users = $ctx->get('search_users', []);

                    return is_array($users)
                        && count($users) === 1
                        && (int) ($users[0]['user_id'] ?? 0) === 10;
                }),
            );

        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::DiscoveryBrowse->value;
        $conversation->context = ['bot_product' => true];

        $flow = $this->makeFlow($api, $conversations);

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'callback_query',
            externalUserId: '103063134',
            text: null,
            callbackQueryId: 'cq1',
            callbackData: BotDiscoveryFlow::CALLBACK_PREFIX.'m:new',
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 103063134, 'first_name' => 'Hassan'],
            chat: ['id' => 103063134, 'type' => 'private'],
        );

        $this->assertTrue($flow->handleCallback($conversation, $update));
    }

    #[Test]
    public function opposite_gender_value_maps_male_to_female(): void
    {
        $flow = $this->makeFlow($this->createMock(BotMemberApi::class));
        $method = new \ReflectionMethod(BotDiscoveryFlow::class, 'oppositeGenderValue');
        $method->setAccessible(true);

        $this->assertSame('Female', $method->invoke($flow, ['gender' => 'male']));
        $this->assertSame('Male', $method->invoke($flow, ['gender' => 'female']));
        $this->assertNull($method->invoke($flow, ['gender' => '']));
    }

    #[Test]
    public function profile_card_caption_shows_tags_not_self_desired_text(): void
    {
        $telegram = new FakeTelegramMessenger;
        $photos = $this->createMock(BotProfilePhotoSender::class);
        $photos->expects($this->once())
            ->method('send')
            ->willReturnCallback(function ($chatId, $user, $params) use ($telegram) {
                $telegram->sendPhoto($chatId, 'file', $params);

                return 1;
            });

        $flow = new BotDiscoveryFlow(
            $this->createMock(BotMemberApi::class),
            new MemberResponseMapper,
            $this->createMock(ConversationRepositoryInterface::class),
            $telegram,
            new TelegramKeyboardBuilder,
            $this->createMock(BotMenuBuilder::class),
            $photos,
            new MiniAppUrlBuilder,
        );

        $method = new \ReflectionMethod(BotDiscoveryFlow::class, 'sendProfileCard');
        $method->setAccessible(true);
        $method->invoke($flow, '103063134', [
            'user_id' => 42,
            'display_name' => 'سارا',
            'age' => 24,
            'height' => 165,
            'gender_label' => 'زن',
            'bio' => 'سلام',
            'self_text' => 'این نباید بیاد',
            'desired_text' => 'این هم نه',
            'tags' => [
                ['id' => 1, 'name' => 'کوهنوردی'],
                ['id' => 2, 'name' => 'سینما'],
            ],
            'liked' => false,
            'is_verified' => true,
        ], ['index' => 0, 'total' => 1, 'title' => '🧊 هم‌استانی‌ها']);

        $caption = (string) ($telegram->sent[0]['text'] ?? '');
        $this->assertStringContainsString('🏷', $caption);
        $this->assertStringContainsString('کوهنوردی', $caption);
        $this->assertStringContainsString('سینما', $caption);
        $this->assertStringNotContainsString('این نباید بیاد', $caption);
        $this->assertStringNotContainsString('این هم نه', $caption);
    }

    private function makeFlow(
        BotMemberApi $api,
        ?ConversationRepositoryInterface $conversations = null,
        ?FakeTelegramMessenger $telegram = null,
    ): BotDiscoveryFlow {
        return new BotDiscoveryFlow(
            $api,
            new MemberResponseMapper,
            $conversations ?? $this->createMock(ConversationRepositoryInterface::class),
            $telegram ?? new FakeTelegramMessenger,
            new TelegramKeyboardBuilder,
            $this->createMock(BotMenuBuilder::class),
            $this->createMock(BotProfilePhotoSender::class),
            new MiniAppUrlBuilder,
        );
    }
}
