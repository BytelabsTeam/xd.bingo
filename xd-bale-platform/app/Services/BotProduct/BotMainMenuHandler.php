<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\Telegram\BotMenuBuilder;

/**
 * Routes preview-user menu presses and bot-product callbacks.
 * Returns true when the update is consumed.
 */
class BotMainMenuHandler
{
    public function __construct(
        private readonly BotPreviewRegistry $preview,
        private readonly BotOnboardingGate $onboarding,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly BotMenuBuilder $menuBuilder,
        private readonly BotRandomMatchFlow $randomMatch,
        private readonly BotDiscoveryFlow $discovery,
        private readonly BotPlansFlow $plans,
        private readonly BotProfileFlow $profile,
        private readonly BotReferralFlow $referral,
        private readonly BotActiveChatFlow $activeChat,
    ) {}

    public function handle(TelegramUpdateData $update): bool
    {
        if (! $this->preview->isPreview($update->externalUserId)) {
            return false;
        }

        $conversation = $this->conversations->findByExternalUserId($update->externalUserId)
            ?? $this->conversations->firstOrCreate($update->externalUserId);

        if ($update->callbackData !== null) {
            return $this->handleCallback($conversation, $update);
        }

        if ($update->type !== 'message') {
            return false;
        }

        if ($conversation->stateEnum() === ConversationState::ChatActive) {
            return $this->activeChat->handleMessage($conversation, $update);
        }

        if ($conversation->stateEnum() === ConversationState::ProfileWizard
            && $this->profile->handleWizardMessage($conversation, $update)) {
            return true;
        }

        if ($this->discovery->handleComposeMessage($conversation, $update)) {
            return true;
        }

        $text = trim((string) ($update->text ?? ''));

        if ($text === '') {
            return false;
        }

        if ($text === BotMenuLabels::BACK_MENU) {
            $this->returnToMainMenu($conversation, $update->externalUserId);

            return true;
        }

        if ($text === BotMenuLabels::CANCEL_SEARCH
            && $conversation->stateEnum() === ConversationState::RandomMatchSearching) {
            $this->randomMatch->cancel($conversation, $update->externalUserId);

            return true;
        }

        if ($text === BotMenuLabels::LEAVE_CHAT
            && $conversation->stateEnum() === ConversationState::ChatActive) {
            $this->activeChat->leave($conversation, $update->externalUserId);

            return true;
        }

        if (! BotMenuLabels::isFeatureButton($text)) {
            return false;
        }

        // Open-app is a web_app reply button — Telegram opens it without sending text.
        if (! $this->onboarding->isCompleted($update->externalUserId)) {
            $this->onboarding->guideToMiniApp($update->externalUserId);

            return true;
        }

        return match ($text) {
            BotMenuLabels::CONNECT => $this->runConnect($conversation, $update->externalUserId),
            BotMenuLabels::SEARCH => $this->runSearch($conversation, $update->externalUserId),
            BotMenuLabels::PLANS => $this->runPlans($conversation, $update->externalUserId),
            BotMenuLabels::PROFILE => $this->runProfile($conversation, $update->externalUserId),
            BotMenuLabels::REFERRAL => $this->runReferral($conversation, $update->externalUserId),
            default => false,
        };
    }

    private function handleCallback(TelegramConversation $conversation, TelegramUpdateData $update): bool
    {
        $data = (string) $update->callbackData;

        if ($data === 'bp:home') {
            if ($update->callbackQueryId !== null) {
                $this->telegram->answerCallbackQuery($update->callbackQueryId);
            }
            $this->returnToMainMenu($conversation, $update->externalUserId);

            return true;
        }

        if (str_starts_with($data, BotDiscoveryFlow::CALLBACK_PREFIX)
            || str_starts_with($data, BotProfileFlow::CALLBACK_PREFIX)) {
            if (! $this->onboarding->isCompleted($update->externalUserId)) {
                if ($update->callbackQueryId !== null) {
                    $this->telegram->answerCallbackQuery($update->callbackQueryId);
                }
                $this->onboarding->guideToMiniApp($update->externalUserId);

                return true;
            }
        }

        if ($this->discovery->handleCallback($conversation, $update)) {
            return true;
        }

        if ($this->profile->handleCallback($conversation, $update)) {
            return true;
        }

        return false;
    }

    private function runConnect(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->randomMatch->start($conversation, $externalUserId);

        return true;
    }

    private function runSearch(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->discovery->start($conversation, $externalUserId);

        return true;
    }

    private function runPlans(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->plans->show($conversation, $externalUserId);

        return true;
    }

    private function runProfile(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->profile->show($conversation, $externalUserId);

        return true;
    }

    private function runReferral(TelegramConversation $conversation, string $externalUserId): bool
    {
        $this->referral->show($conversation, $externalUserId);

        return true;
    }

    private function returnToMainMenu(TelegramConversation $conversation, string $externalUserId): void
    {
        if ($conversation->stateEnum() === ConversationState::RandomMatchSearching) {
            $this->randomMatch->cancel($conversation, $externalUserId);

            return;
        }

        if ($conversation->stateEnum() === ConversationState::ChatActive) {
            $this->activeChat->leave($conversation, $externalUserId);

            return;
        }

        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext(['bot_product' => true]),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::backToMenu(),
            $this->menuBuilder->buildPreviewMainMenu(),
        );
    }
}
