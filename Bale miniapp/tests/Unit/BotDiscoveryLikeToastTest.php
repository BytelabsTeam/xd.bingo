<?php

namespace Tests\Unit;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\PlanGateException;
use App\Models\TelegramConversation;
use App\Services\BotProduct\BotDiscoveryFlow;
use App\Services\BotProduct\BotMemberApi;
use App\Services\BotProduct\BotProductMessages;
use App\Services\BotProduct\BotProfilePhotoSender;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fakes\FakeTelegramMessenger;
use Tests\TestCase;

class BotDiscoveryLikeToastTest extends TestCase
{
    #[Test]
    public function like_success_answers_callback_without_chat_message(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('sendLike')
            ->with('103063134', 42)
            ->willReturn(['matched' => false]);

        $conversations = $this->createMock(ConversationRepositoryInterface::class);
        $conversations->expects($this->once())->method('updateState');

        $telegram = new FakeTelegramMessenger;
        $flow = $this->makeFlow($api, $conversations, $telegram);

        $conversation = $this->conversation([
            ['user_id' => 42, 'display_name' => 'Sara', 'liked' => false],
        ]);

        $this->assertTrue($flow->handleCallback($conversation, $this->likeUpdate()));

        $this->assertCount(1, $telegram->answered);
        $this->assertSame(BotProductMessages::likeSent(), $telegram->answered[0]['params']['text'] ?? null);
        $this->assertFalse($telegram->answered[0]['params']['show_alert'] ?? true);
        $this->assertSame([], $telegram->sent);
    }

    #[Test]
    public function already_liked_error_toasts_without_chat_message(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('sendLike')
            ->willThrowException(new BusinessRuleException('Already liked', 'like.already_liked'));

        $conversations = $this->createMock(ConversationRepositoryInterface::class);
        $conversations->expects($this->once())->method('updateState');

        $telegram = new FakeTelegramMessenger;
        $flow = $this->makeFlow($api, $conversations, $telegram);

        $this->assertTrue($flow->handleCallback(
            $this->conversation([['user_id' => 42, 'display_name' => 'Sara']]),
            $this->likeUpdate(),
        ));

        $this->assertSame(BotProductMessages::alreadyLiked(), $telegram->answered[0]['params']['text'] ?? null);
        $this->assertSame([], $telegram->sent);
    }

    #[Test]
    public function primary_face_required_toasts_persian_copy(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('sendLike')
            ->willThrowException(new BusinessRuleException(
                'Primary face required',
                'profile.primary_face_required',
            ));

        $conversations = $this->createMock(ConversationRepositoryInterface::class);
        $conversations->expects($this->never())->method('updateState');

        $telegram = new FakeTelegramMessenger;
        $flow = $this->makeFlow($api, $conversations, $telegram);

        $this->assertTrue($flow->handleCallback(
            $this->conversation([['user_id' => 42, 'display_name' => 'Sara']]),
            $this->likeUpdate(),
        ));

        $this->assertSame(BotProductMessages::primaryFaceRequired(), $telegram->answered[0]['params']['text'] ?? null);
        $this->assertTrue($telegram->answered[0]['params']['show_alert'] ?? false);
        $this->assertSame([], $telegram->sent);
    }

    #[Test]
    public function plan_gate_shows_alert_toast(): void
    {
        $api = $this->createMock(BotMemberApi::class);
        $api->expects($this->once())
            ->method('sendLike')
            ->willThrowException(new PlanGateException(
                errorCode: 'plan.access_denied',
                status: 403,
                params: ['feature' => 'like'],
            ));

        $telegram = new FakeTelegramMessenger;
        $flow = $this->makeFlow($api, $this->createMock(ConversationRepositoryInterface::class), $telegram);

        $this->assertTrue($flow->handleCallback(
            $this->conversation([['user_id' => 42]]),
            $this->likeUpdate(),
        ));

        $this->assertSame(BotProductMessages::likePlanGate(), $telegram->answered[0]['params']['text'] ?? null);
        $this->assertTrue($telegram->answered[0]['params']['show_alert'] ?? false);
        $this->assertSame([], $telegram->sent);
    }

    /**
     * @param  list<array<string, mixed>>  $users
     */
    private function conversation(array $users): TelegramConversation
    {
        $conversation = new TelegramConversation;
        $conversation->external_user_id = '103063134';
        $conversation->state = ConversationState::DiscoveryBrowse->value;
        $conversation->context = [
            'bot_product' => true,
            'search_users' => $users,
        ];

        return $conversation;
    }

    private function likeUpdate(): TelegramUpdateData
    {
        return new TelegramUpdateData(
            updateId: 1,
            type: 'callback_query',
            externalUserId: '103063134',
            text: null,
            callbackQueryId: 'cq-like',
            callbackData: BotDiscoveryFlow::CALLBACK_PREFIX.'like:42',
            messageId: 10,
            replyToMessageId: null,
            startPayload: null,
            hasUnsupportedMedia: false,
            raw: [],
            from: ['id' => 103063134],
            chat: ['id' => 103063134, 'type' => 'private'],
        );
    }

    private function makeFlow(
        BotMemberApi $api,
        ConversationRepositoryInterface $conversations,
        FakeTelegramMessenger $telegram,
    ): BotDiscoveryFlow {
        return new BotDiscoveryFlow(
            $api,
            new MemberResponseMapper,
            $conversations,
            $telegram,
            new TelegramKeyboardBuilder,
            $this->createMock(BotMenuBuilder::class),
            $this->createMock(BotProfilePhotoSender::class),
            new MiniAppUrlBuilder,
        );
    }
}
