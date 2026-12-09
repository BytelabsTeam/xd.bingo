<?php

namespace App\Services\Telegram;

use App\Services\BotProduct\BotMenuLabels;

class BotMenuBuilder
{
    public function __construct(
        private readonly TelegramKeyboardBuilder $keyboard,
        private readonly MiniAppUrlBuilder $miniAppUrls,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function buildOpenAppButton(): array
    {
        return [
            'reply_markup' => $this->keyboard->inlineKeyboard([
                [
                    $this->keyboard->webAppInlineButton(
                        '🚀 باز کردن اپ',
                        $this->miniAppUrls->build(),
                    ),
                ],
            ]),
        ];
    }

    /**
     * Welcome /start keyboard.
     * Incomplete: only Mini App button (bot onboarding starts automatically).
     * Complete: Find Someone + support.
     *
     * @return array<string, mixed>
     */
    public function buildWelcomeButtons(bool $onboardingIncomplete = false): array
    {
        if ($onboardingIncomplete) {
            return [
                'reply_markup' => $this->keyboard->inlineKeyboard([
                    [
                        $this->keyboard->webAppInlineButton(
                            'Find Someone',
                            $this->miniAppUrls->build(),
                        ),
                    ],
                ]),
            ];
        }

        return [
            'reply_markup' => $this->keyboard->inlineKeyboard([
                [
                    $this->keyboard->webAppInlineButton(
                        'Find Someone',
                        $this->miniAppUrls->build(),
                    ),
                ],
                [
                    [
                        'text' => '💬 ارتباط با پشتیبانی',
                        // Must match SupportTicketService::BEGIN_CALLBACK
                        'callback_data' => 'support:begin',
                    ],
                ],
            ]),
        ];
    }

    /**
     * Incomplete-onboarding gate: continue in bot or open Mini App.
     *
     * @return array<string, mixed>
     */
    public function buildOnboardingGateButtons(): array
    {
        return [
            'reply_markup' => $this->keyboard->inlineKeyboard([
                [
                    [
                        'text' => 'شروع آنبوردینگ',
                        'callback_data' => 'bp:ob:start',
                    ],
                ],
                [
                    $this->keyboard->webAppInlineButton(
                        BotMenuLabels::OPEN_APP,
                        $this->miniAppUrls->build(),
                    ),
                ],
            ]),
        ];
    }

    /**
     * Preview-only persistent Reply Keyboard for in-bot product features.
     *
     * @return array<string, mixed>
     */
    public function buildPreviewMainMenu(): array
    {
        return [
            'reply_markup' => $this->keyboard->replyKeyboard([
                [BotMenuLabels::CONNECT],
                [BotMenuLabels::SEARCH],
                [BotMenuLabels::PLANS, BotMenuLabels::PROFILE],
                [BotMenuLabels::REFERRAL],
                [
                    $this->keyboard->webAppButton(
                        BotMenuLabels::OPEN_APP,
                        $this->miniAppUrls->build(),
                    ),
                ],
            ]),
        ];
    }

    /**
     * Hide the bottom reply keyboard (Telegram allows only one reply_markup type per message).
     *
     * @return array<string, mixed>
     */
    public function buildRemoveReplyKeyboard(): array
    {
        return [
            'reply_markup' => $this->keyboard->removeReplyKeyboard(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildSearchingKeyboard(): array
    {
        return [
            'reply_markup' => $this->keyboard->replyKeyboard([
                [BotMenuLabels::CANCEL_SEARCH],
                [BotMenuLabels::BACK_MENU],
            ]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function buildActiveChatKeyboard(): array
    {
        return [
            'reply_markup' => $this->keyboard->replyKeyboard([
                [BotMenuLabels::LEAVE_CHAT],
                [BotMenuLabels::BACK_MENU],
            ]),
        ];
    }
}
