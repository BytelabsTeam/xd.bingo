<?php

namespace App\Services\BotProduct;

use App\Contracts\Conversation\ConversationRepositoryInterface;
use App\Contracts\Core\AccountClientInterface;
use App\Contracts\Telegram\TelegramMessengerInterface;
use App\DTO\Conversation\ConversationContext;
use App\Enums\ConversationState;
use App\Enums\MatchPreference;
use App\Exceptions\BusinessRuleException;
use App\Exceptions\CoreApiException;
use App\Exceptions\PlanGateException;
use App\Models\TelegramConversation;
use App\Services\MiniApp\Support\MemberResponseMapper;
use App\Services\Telegram\BotMenuBuilder;
use App\Support\PrimaryFacePolicy;
use Illuminate\Support\Facades\Log;

class BotRandomMatchFlow
{
    public function __construct(
        private readonly BotMemberApi $api,
        private readonly AccountClientInterface $account,
        private readonly MemberResponseMapper $mapper,
        private readonly ConversationRepositoryInterface $conversations,
        private readonly TelegramMessengerInterface $telegram,
        private readonly BotMenuBuilder $menuBuilder,
    ) {}

    public function start(TelegramConversation $conversation, string $externalUserId): void
    {
        try {
            try {
                $this->account->setActivePlatform($externalUserId);
            } catch (\Throwable) {
            }

            $joinResponse = $this->api->joinRandomMatch($externalUserId, [
                'match_preference' => MatchPreference::Anyone->value,
            ]);

            try {
                $status = $this->api->randomMatchStatus($externalUserId);
            } catch (\Throwable) {
                $status = $joinResponse;
            }

            $result = $this->mapper->mapJoinQueue($status, [
                'total_charged' => (int) ($joinResponse['total_charged'] ?? 0),
                'session_id' => (int) (
                    $status['session']['id']
                    ?? $status['session_id']
                    ?? $joinResponse['session']['id']
                    ?? $joinResponse['session_id']
                    ?? 0
                ),
            ]);
        } catch (PlanGateException) {
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::planGate(),
                $this->menuBuilder->buildPreviewMainMenu(),
            );

            return;
        } catch (BusinessRuleException $e) {
            if (PrimaryFacePolicy::isSocialGateCode($e->errorCode)) {
                $this->telegram->sendMessage(
                    $externalUserId,
                    BotProductMessages::primaryFaceRequired(),
                    $this->menuBuilder->buildOpenAppButton(),
                );

                return;
            }
            Log::warning('bot_product_random_match_join_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::genericError(),
                $this->menuBuilder->buildPreviewMainMenu(),
            );

            return;
        } catch (CoreApiException $e) {
            Log::warning('bot_product_random_match_join_failed', [
                'external_user_id' => $externalUserId,
                'status' => $e->statusCode,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::genericError(),
                $this->menuBuilder->buildPreviewMainMenu(),
            );

            return;
        } catch (\Throwable $e) {
            Log::warning('bot_product_random_match_join_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
            $this->telegram->sendMessage(
                $externalUserId,
                BotProductMessages::genericError(),
                $this->menuBuilder->buildPreviewMainMenu(),
            );

            return;
        }

        if (! empty($result['matched'])) {
            $sessionId = (int) ($result['session_id'] ?? 0);
            $this->activateChat($conversation, $externalUserId, $sessionId);

            return;
        }

        $this->conversations->updateState(
            $conversation,
            ConversationState::RandomMatchSearching,
            new ConversationContext(['bot_product' => true]),
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::searching(),
            $this->menuBuilder->buildSearchingKeyboard(),
        );
    }

    public function cancel(TelegramConversation $conversation, string $externalUserId): void
    {
        try {
            $this->api->leaveRandomMatch($externalUserId);
        } catch (\Throwable $e) {
            Log::warning('bot_product_random_match_leave_failed', [
                'external_user_id' => $externalUserId,
                'message' => $e->getMessage(),
            ]);
        }

        $this->conversations->updateState(
            $conversation,
            ConversationState::MainMenu,
            new ConversationContext,
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::searchCancelled(),
            $this->menuBuilder->buildPreviewMainMenu(),
        );
    }

    public function activateChat(
        TelegramConversation $conversation,
        string $externalUserId,
        int $sessionId,
    ): void {
        $context = new ConversationContext([
            'bot_product' => true,
            'chat_session_id' => $sessionId > 0 ? $sessionId : null,
        ]);

        $this->conversations->updateState(
            $conversation,
            ConversationState::ChatActive,
            $context,
        );

        $this->telegram->sendMessage(
            $externalUserId,
            BotProductMessages::matchFoundInBot(),
            $this->menuBuilder->buildActiveChatKeyboard(),
        );
    }
}
