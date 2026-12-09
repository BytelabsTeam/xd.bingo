<?php

namespace Tests\Unit;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\ProfilePhotoClientInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramDownloadedFile;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Exceptions\BusinessRuleException;
use App\Models\TelegramConversation;
use App\Services\BotProduct\BotMemberApi;
use App\Services\BotProduct\BotProductMessages;
use App\Services\BotProduct\BotProfileFlow;
use App\Services\BotProduct\BotProfilePhotoSender;
use App\Services\MiniApp\Location\LocationService;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\TelegramFileDownloader;
use App\Services\Telegram\TelegramKeyboardBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class BotProfileFlowTest extends TestCase
{
    #[Test]
    public function show_sends_rich_profile_with_plan_tags_and_edit_actions(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('getProfile')
            ->willReturn([
                'display_name' => 'Hassan',
                'gender' => 'Male',
                'age' => 28,
                'height' => 178,
                'bio' => 'سلام',
                'self_text' => 'کوهنورد',
                'desired_text' => 'طبیعت‌گرد',
                'own_tags' => [
                    ['id' => 1, 'name' => 'کوهنوردی'],
                ],
                'province' => ['id' => 8, 'name_fa' => 'تهران'],
                'city' => ['id' => 1, 'name_fa' => 'تهران'],
                'photos' => [
                    ['url' => 'https://example.test/a.jpg', 'is_primary' => true, 'sort_order' => 0],
                ],
            ]);
        $api->expects($this->once())
            ->method('plansMe')
            ->willReturn([
                'subscription' => [
                    'plan' => ['name' => 'Plus', 'code' => 'plus'],
                ],
            ]);

        $telegram = new FakeTelegramMessenger;
        $photos = $this->createMock(BotProfilePhotoSender::class);
        $photos->expects($this->once())
            ->method('send')
            ->willReturnCallback(function ($chatId, $user, $params) use ($telegram) {
                $telegram->sendPhoto($chatId, 'file', $params);

                return 1;
            });

        $conversations = $this->createMock(ConversationRepositoryInterface::class);
        $conversations->expects($this->once())
            ->method('updateState')
            ->with(
                $this->isInstanceOf(TelegramConversation::class),
                ConversationState::MainMenu,
                $this->isInstanceOf(ConversationContext::class),
            );

        $flow = new BotProfileFlow(
            $api,
            new MemberResponseMapper,
            $conversations,
            $telegram,
            new TelegramKeyboardBuilder,
            $this->createMock(BotMenuBuilder::class),
            $photos,
            $this->createMock(LocationService::class),
            $this->createMock(ProfilePhotoClientInterface::class),
            $this->createMock(TelegramFileDownloader::class),
        );

        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::MainMenu->value;
        $conversation->context = ['bot_product' => true];

        $flow->show($conversation, '103063134');

        $bodies = array_map(
            static fn (array $msg): string => (string) ($msg['text'] ?? ''),
            $telegram->sent,
        );
        $joined = implode("\n", $bodies);
        $this->assertStringContainsString('پلن: <b>Plus</b>', $joined);
        $this->assertStringContainsString('178', $joined);
        $this->assertStringContainsString('🏷', $joined);
        $this->assertStringContainsString('کوهنوردی', $joined);
        $this->assertStringContainsString('کوهنورد', $joined);

        $withMarkup = null;
        foreach ($telegram->sent as $msg) {
            if (isset($msg['params']['reply_markup'])) {
                $withMarkup = $msg;
            }
        }
        $this->assertNotNull($withMarkup);
        $encoded = json_encode($withMarkup['params']['reply_markup'] ?? []);
        $this->assertIsString($encoded);
        $this->assertStringContainsString('bp:prof:height', $encoded);
        $this->assertStringContainsString('bp:prof:photo', $encoded);
        $this->assertStringNotContainsString('bp:prof:tag', $encoded);
    }

    #[Test]
    public function primary_photo_upload_without_face_asks_for_a_face_photo(): void
    {
        $files = $this->createMock(TelegramFileDownloader::class);
        $files->expects($this->once())
            ->method('download')
            ->willReturn(new TelegramDownloadedFile('bytes', 'image/jpeg', 'profile.jpg'));

        $profilePhotos = $this->createMock(ProfilePhotoClientInterface::class);
        $profilePhotos->expects($this->once())
            ->method('uploadPrimaryPhoto')
            ->with('103063134', $this->callback(static function (array $file): bool {
                return ($file['fileName'] ?? '') === 'profile.jpg';
            }))
            ->willThrowException(new BusinessRuleException(
                'No face',
                'profile.no_face_detected',
            ));

        $menu = $this->createMock(BotMenuBuilder::class);
        $menu->expects($this->once())
            ->method('buildOpenAppButton')
            ->willReturn(['reply_markup' => ['inline_keyboard' => []]]);

        $telegram = new FakeTelegramMessenger;
        $flow = new BotProfileFlow(
            $this->createMock(BotMemberApi::class),
            new MemberResponseMapper,
            $this->createMock(ConversationRepositoryInterface::class),
            $telegram,
            new TelegramKeyboardBuilder,
            $menu,
            $this->createMock(BotProfilePhotoSender::class),
            $this->createMock(LocationService::class),
            $profilePhotos,
            $files,
        );

        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::ProfileWizard->value;
        $conversation->context = ['bot_product' => true, 'profile_edit' => 'photo'];

        $update = new TelegramUpdateData(
            updateId: 1,
            type: 'message',
            externalUserId: '103063134',
            text: null,
            callbackQueryId: null,
            callbackData: null,
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: null,
            chat: null,
            photoFileId: 'file-1',
        );

        $this->assertTrue($flow->handleWizardMessage($conversation, $update));
        $this->assertSame(
            BotProductMessages::primaryPhotoNeedsFace(),
            $telegram->sent[0]['text'] ?? null,
        );
    }
}
