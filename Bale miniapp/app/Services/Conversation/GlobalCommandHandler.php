<?php

namespace App\Services\Conversation;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Models\TelegramConversation;
use App\Services\BotProduct\BotOnboardingFlow;
use App\Services\BotProduct\BotOnboardingGate;
use App\Services\BotProduct\BotPreviewRegistry;
use App\Services\BotProduct\BotWelcomeSender;

class GlobalCommandHandler
{
    public function __construct(
        private readonly ConversationRepositoryInterface $conversations,
        private readonly BotWelcomeSender $welcomeSender,
        private readonly BotOnboardingGate $onboardingGate,
        private readonly BotOnboardingFlow $onboardingFlow,
        private readonly BotPreviewRegistry $preview,
    ) {}

    public function handles(TelegramUpdateData $update): bool
    {
        if ($update->type !== 'message' || $update->text === null) {
            return false;
        }

        if ($update->startPayload !== null && $update->startPayload !== '') {
            return false;
        }

        return str_starts_with(trim($update->text), '/start');
    }

    public function handle(TelegramConversation $conversation, TelegramUpdateData $update): HandlerResult
    {
        $externalUserId = $update->externalUserId;
        $isPreview = $this->preview->isPreview($externalUserId);
        $incomplete = ! $isPreview && ! $this->onboardingGate->isCompleted($externalUserId);

        if ($incomplete) {
            // Short welcome + mini-app only, then start bot onboarding immediately.
            $this->welcomeSender->sendWelcome($externalUserId);
            $this->onboardingFlow->begin($conversation, $externalUserId);

            return new HandlerResult;
        }

        $this->conversations->updateState($conversation, ConversationState::MainMenu);
        $this->welcomeSender->sendWelcome($externalUserId);

        return new HandlerResult;
    }
}
