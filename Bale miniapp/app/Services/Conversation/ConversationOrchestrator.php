<?php

namespace App\Services\Conversation;

use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Telegram\TelegramUpdateData;
use App\Enums\ConversationState;
use App\Services\BotProduct\BotMainMenuHandler;
use App\Services\BotProduct\BotOnboardingFlow;
use App\Services\BotProduct\BotPreviewRegistry;
use App\Services\ChatReply\ChatReplyConversationHandler;
use App\Services\Support\SupportConversationHandler;
use Illuminate\Support\Facades\Log;

class ConversationOrchestrator
{
    public function __construct(
        private readonly UpdatePreprocessor $preprocessor,
        private readonly GlobalCommandHandler $globalCommands,
        private readonly AdminCommandHandler $adminCommands,
        private readonly OutboundMessageDispatcher $dispatcher,
        private readonly TelegramMessengerInterface $telegram,
        private readonly SupportConversationHandler $support,
        private readonly ChatReplyConversationHandler $chatReply,
        private readonly BotOnboardingFlow $botOnboarding,
        private readonly BotMainMenuHandler $botProduct,
        private readonly BotPreviewRegistry $preview,
    ) {}

    public function process(TelegramUpdateData $update): ProcessOutcome
    {
        $conversation = $this->preprocessor->prepare($update);

        if ($conversation === null) {
            Log::info('[telegram-webhook] duplicate_or_stale_update', [
                'update_id' => $update->updateId,
                'external_user_id' => $update->externalUserId,
            ]);

            return ProcessOutcome::Duplicate;
        }

        // Support runs first so photo/text updates inside an active ticket are
        // consumed before the generic "unsupported media" guard, and so slash
        // commands (e.g. /start) can cleanly break out of compose modes.
        if ($this->support->handle($update)) {
            return ProcessOutcome::Processed;
        }

        // Quick-reply from ChatMessageReceived notifications (text/media → Core).
        if ($this->chatReply->handle($update)) {
            return ProcessOutcome::Processed;
        }

        // In-bot AI onboarding (all users) — before media guards so photos work.
        if ($this->botOnboarding->handles($update, $conversation)
            && $this->botOnboarding->handle($conversation, $update)) {
            return ProcessOutcome::Processed;
        }

        // Preview in-bot product menu / chat / discovery callbacks.
        if ($this->botProduct->handle($update)) {
            return ProcessOutcome::Processed;
        }

        if ($this->adminCommands->handles($update)) {
            $this->adminCommands->handle($update);

            return ProcessOutcome::Processed;
        }

        // Preview users in ChatActive already handled media above; skip legacy guards.
        $isPreviewChatActive = $this->preview->isPreview($update->externalUserId)
            && $conversation->stateEnum() === ConversationState::ChatActive;

        $isOnboardingWizard = $conversation->stateEnum() === ConversationState::OnboardingWizard;

        if (! $isPreviewChatActive && ! $isOnboardingWizard && $update->hasUnsupportedMedia) {
            $this->telegram->sendMessage(
                $update->externalUserId,
                'در نسخه فعلی فقط پیام متنی پشتیبانی می‌شود.',
            );

            return ProcessOutcome::Processed;
        }

        if (! $isPreviewChatActive && ! $isOnboardingWizard
            && ($update->photoFileId !== null || $update->mediaFileId !== null)) {
            $this->telegram->sendMessage(
                $update->externalUserId,
                'ارسال رسانه فقط در مینی‌اپ یا از دکمه «پاسخ دادن» روی نوتیف گفتگو امکان‌پذیر است.',
            );

            return ProcessOutcome::Processed;
        }

        if ($this->globalCommands->handles($update)) {
            $this->dispatcher->dispatch(
                $update,
                $this->globalCommands->handle($conversation, $update),
            );

            return ProcessOutcome::Processed;
        }

        if ($update->callbackQueryId !== null) {
            $this->telegram->answerCallbackQuery($update->callbackQueryId);
        }

        return ProcessOutcome::Processed;
    }
}
