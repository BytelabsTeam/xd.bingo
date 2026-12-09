<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\Telegram\BotMenuBuilder;
use App\Services\Telegram\MiniAppUrlBuilder;
use App\Services\Telegram\TelegramKeyboardBuilder;

/**
 * Plan purchase lives in the Mini App. Bot only deep-links to /miniapp/plans.
 */
class BotPlansFlow
{
    public function __construct(
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly MiniAppUrlBuilder $miniAppUrls,
    ) {}

    public function show(TelegramConversation $conversation, string $externalUserId): void
    {
        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext(['bot_product' => true]),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::plansIntro(),
            [
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        $this->keyboard->webAppInlineButton(
                            '💎 مشاهده و خرید پلن',
                            $this->miniAppUrls->buildPlans(),
                        ),
                    ],
                    [
                        [
                            'text' => '🏠 منوی اصلی',
                            'callback_data' => 'bp:home',
                        ],
                    ],
                ]),
            ],
        );
    }
}
