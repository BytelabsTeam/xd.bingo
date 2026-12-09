<?php

namespace App\Services\Games\TruthOrDare;

use App\Enums\ChatGamePhase;
use App\Enums\ChatGameSessionStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\GameType;
use App\Enums\PlanFeatureKey;
use App\Enums\MemberEventType;
use App\Enums\MessageContentType;
use App\Enums\ProductGame;
use App\Enums\ProductSettingKey;
use App\Enums\TruthOrDareCategoryCode;
use App\Enums\TruthOrDareGameAction;
use App\Enums\TruthOrDareMode;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatGameSessionResource;
use App\Models\ChatGameSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\TruthOrDareQuestion;
use App\Models\TruthOrDareQuestionCategory;
use App\Models\User;
use App\Services\Chat\ChatAiSuggestionService;
use App\Services\Chat\ChatInboxService;
use App\Services\Chat\ChatSessionAccessGuard;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Plan\PlanGateService;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class TruthOrDareGameService
{
    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly PlanGateService $planGate,
        private readonly TruthOrDareQuestionPicker $picker,
        private readonly ProductSettingsService $settings,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly ChatInboxService $inbox,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly IntegrationEventDispatcher $events,
        private readonly ChatAiSuggestionService $aiSuggestion,
        private readonly FeatureGateService $featureGate,
    ) {}

    public function activeGame(User $user, ChatSession $session): ?ChatGameSessionResource
    {
        $this->access->assertCanAccessSession($user, $session);

        $game = $this->findActiveGame($session);
        if ($game === null) {
            return null;
        }

        return new ChatGameSessionResource($game, $user, $session);
    }

    public function start(User $user, ChatSession $session, TruthOrDareMode $mode, bool $chargeStart = true): ChatGameSessionResource
    {
        $this->assertEligibleSession($user, $session);

        if ($this->findActiveGame($session) !== null) {
            throw new BusinessRuleException(
                'A game is already active in this chat.',
                ApiErrorCode::GameAlreadyActive,
            );
        }

        if ($chargeStart) {
            $this->featureGate->assertTruthOrDareStart($user);
            $this->planGate->assertAccess($user, PlanFeatureKey::TruthOrDare);
        }

        return DB::transaction(function () use ($user, $session, $mode): ChatGameSessionResource {
            $game = ChatGameSession::query()->create([
                'chat_session_id' => $session->id,
                'game_type' => GameType::TruthOrDare,
                'mode' => $mode->value,
                'status' => ChatGameSessionStatus::Active,
                'phase' => $mode === TruthOrDareMode::WithModerator
                    ? ChatGamePhase::PickPlayer
                    : ChatGamePhase::PickRoles,
                'state' => [
                    'consecutive_picks' => [],
                ],
                'started_by_id' => $user->id,
                'started_at' => now(),
            ]);

            $this->postSystemMessage($session, $game, 'GameStarted', [
                'body_en' => 'Truth or Dare has started!',
                'body_fa' => 'بازی جرأت یا حقیقت شروع شد!',
                'mode' => $mode->value,
            ]);

            if ($mode === TruthOrDareMode::WithModerator) {
                $this->advanceToPickPlayer($game->fresh(), $session);
            } else {
                $this->advanceToPickRoles($game->fresh(), $session);
            }

            $game = $game->fresh();
            $this->broadcastGameUpdate($session, $game);
            $this->dispatchGameStarted($user, $session, $game);

            return new ChatGameSessionResource($game, $user, $session);
        });
    }

    /** @param  array<string, mixed>  $payload */
    public function performAction(User $user, ChatSession $session, TruthOrDareGameAction $action, array $payload = []): ChatGameSessionResource
    {
        $this->access->assertCanAccessSession($user, $session);

        $game = $this->findActiveGame($session);
        if ($game === null) {
            throw new BusinessRuleException(
                'No active game in this chat.',
                ApiErrorCode::GameNotActive,
            );
        }

        if ($action === TruthOrDareGameAction::AiAsk) {
            $this->featureGate->assertGame($user, ProductGame::TruthOrDareAiAsk);
        }

        $mode = $game->mode instanceof TruthOrDareMode
            ? $game->mode
            : TruthOrDareMode::from((string) $game->mode);

        return match ($mode) {
            TruthOrDareMode::WithModerator => $this->performModeratorAction($user, $session, $game, $action, $payload),
            TruthOrDareMode::UsersAskEachOther => $this->performUsersAskAction($user, $session, $game, $action, $payload),
        };
    }

    public function endGame(User $user, ChatSession $session): ChatGameSessionResource
    {
        return $this->performAction($user, $session, TruthOrDareGameAction::EndGame);
    }

    public function aiAskQuestion(User $user, ChatSession $session): ChatGameSessionResource
    {
        return $this->performAction($user, $session, TruthOrDareGameAction::AiAsk);
    }

    /** @param  array<string, mixed>  $payload */
    private function performModeratorAction(
        User $user,
        ChatSession $session,
        ChatGameSession $game,
        TruthOrDareGameAction $action,
        array $payload,
    ): ChatGameSessionResource {
        $state = $game->state ?? [];
        $activeUserId = $state['active_user_id'] ?? null;

        if ($action === TruthOrDareGameAction::EndGame) {
            return $this->finalizeEnd($user, $session, $game);
        }

        if ($activeUserId !== $user->id) {
            throw new BusinessRuleException('It is not your turn.', ApiErrorCode::GameInvalidAction);
        }

        return match ($action) {
            TruthOrDareGameAction::ChooseCategory => $this->handleChooseCategory($user, $session, $game, $payload),
            TruthOrDareGameAction::Reshuffle => $this->handleReshuffle($user, $session, $game),
            TruthOrDareGameAction::Answered => $this->handleAnswered($user, $session, $game),
            TruthOrDareGameAction::Continue => $this->handleContinue($user, $session, $game),
            default => throw new BusinessRuleException('Invalid action.', ApiErrorCode::GameInvalidAction),
        };
    }

    /** @param  array<string, mixed>  $payload */
    private function performUsersAskAction(
        User $user,
        ChatSession $session,
        ChatGameSession $game,
        TruthOrDareGameAction $action,
        array $payload,
    ): ChatGameSessionResource {
        $state = $game->state ?? [];
        $askerId = $state['asker_id'] ?? null;

        if ($action === TruthOrDareGameAction::EndGame) {
            return $this->finalizeEnd($user, $session, $game);
        }

        if ($askerId !== $user->id) {
            throw new BusinessRuleException('Only the asker can perform this action.', ApiErrorCode::GameInvalidAction);
        }

        return match ($action) {
            TruthOrDareGameAction::Continue => $this->handleUsersAskContinue($user, $session, $game),
            TruthOrDareGameAction::AiAsk => $this->handleAiAsk($user, $session, $game),
            default => throw new BusinessRuleException('Invalid action.', ApiErrorCode::GameInvalidAction),
        };
    }

    /** @param  array<string, mixed>  $payload */
    private function handleChooseCategory(User $user, ChatSession $session, ChatGameSession $game, array $payload): ChatGameSessionResource
    {
        if ($game->phase !== ChatGamePhase::PickCategory) {
            throw new BusinessRuleException('Invalid action for current phase.', ApiErrorCode::GameInvalidAction);
        }

        $code = isset($payload['category_code'])
            ? TruthOrDareCategoryCode::tryFrom((string) $payload['category_code'])
            : null;

        if ($code === null) {
            throw new BusinessRuleException('Invalid category.', ApiErrorCode::GameInvalidCategory);
        }

        $category = TruthOrDareQuestionCategory::query()
            ->where('code', $code)
            ->where('is_active', true)
            ->first();

        if ($category === null) {
            throw new BusinessRuleException('Invalid category.', ApiErrorCode::GameInvalidCategory);
        }

        $question = $this->picker->pick($session->id, $code);
        if ($question === null) {
            throw new BusinessRuleException('No questions available.', ApiErrorCode::GameNoQuestions);
        }

        $state = $game->state ?? [];
        $state['category_code'] = $code->value;
        $state['category_id'] = $category->id;
        $state['question_id'] = $question->id;

        $game->update([
            'phase' => ChatGamePhase::QuestionShown,
            'state' => $state,
        ]);

        $displayName = $user->display_name ?? 'Player';
        $this->postSystemMessage($session, $game, 'CategoryChosen', [
            'body_en' => "{$displayName} chose {$category->name_en}.",
            'body_fa' => "{$displayName} دسته «{$category->name_fa}» را انتخاب کرد.",
            'category_code' => $code->value,
            'actor_user_id' => $user->id,
        ]);

        $this->postQuestionMessage($session, $game, $question);

        return $this->finishAction($user, $session, $game->fresh());
    }

    private function handleReshuffle(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        if ($game->phase !== ChatGamePhase::QuestionShown) {
            throw new BusinessRuleException('Invalid action for current phase.', ApiErrorCode::GameInvalidAction);
        }

        $state = $game->state ?? [];
        $code = isset($state['category_code'])
            ? TruthOrDareCategoryCode::tryFrom((string) $state['category_code'])
            : null;

        if ($code === null) {
            throw new BusinessRuleException('No category selected.', ApiErrorCode::GameInvalidAction);
        }

        $question = $this->picker->pick($session->id, $code);
        if ($question === null) {
            throw new BusinessRuleException('No questions available.', ApiErrorCode::GameNoQuestions);
        }

        $state['question_id'] = $question->id;
        $game->update(['state' => $state]);

        $displayName = $user->display_name ?? 'Player';
        $this->postSystemMessage($session, $game, 'QuestionReshuffled', [
            'body_en' => "{$displayName} re-shuffled the question.",
            'body_fa' => "{$displayName} سوال را دوباره انتخاب کرد.",
            'actor_user_id' => $user->id,
        ]);

        $this->postQuestionMessage($session, $game, $question);

        return $this->finishAction($user, $session, $game->fresh());
    }

    private function handleAnswered(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        if ($game->phase !== ChatGamePhase::QuestionShown) {
            throw new BusinessRuleException('Invalid action for current phase.', ApiErrorCode::GameInvalidAction);
        }

        $state = $game->state ?? [];
        if (isset($state['question_id'])) {
            $this->picker->markAnswered($session->id, (int) $state['question_id']);
        }

        $game->update([
            'phase' => ChatGamePhase::AwaitingContinue,
            'state' => $state,
        ]);

        return $this->finishAction($user, $session, $game->fresh());
    }

    private function handleContinue(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        if ($game->phase !== ChatGamePhase::AwaitingContinue) {
            throw new BusinessRuleException('Invalid action for current phase.', ApiErrorCode::GameInvalidAction);
        }

        return $this->advanceToPickPlayer($game, $session);
    }

    private function handleUsersAskContinue(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        if (! in_array($game->phase, [ChatGamePhase::AskerTurn, ChatGamePhase::Discussion], true)) {
            throw new BusinessRuleException('Invalid action for current phase.', ApiErrorCode::GameInvalidAction);
        }

        return $this->advanceToPickRoles($game, $session);
    }

    private function handleAiAsk(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        if ($game->phase !== ChatGamePhase::AskerTurn) {
            throw new BusinessRuleException('Invalid action for current phase.', ApiErrorCode::GameInvalidAction);
        }

        $text = $this->aiSuggestion->generateTodQuestion($user, $session, $game);
        $this->planGate->assertAccess($user, PlanFeatureKey::TruthOrDare);

        $state = $game->state ?? [];

        $this->postSystemMessage($session, $game, 'AiQuestionAsked', [
            'body_en' => $text,
            'body_fa' => $text,
            'actor_user_id' => $user->id,
            'ai_generated' => true,
        ]);

        $game->update([
            'phase' => ChatGamePhase::Discussion,
            'state' => $state,
        ]);

        return $this->finishAction($user, $session, $game->fresh());
    }

    private function finalizeEnd(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        $game->update([
            'status' => ChatGameSessionStatus::Ended,
            'phase' => ChatGamePhase::Ended,
            'ended_by_id' => $user->id,
            'ended_at' => now(),
        ]);

        $this->postSystemMessage($session, $game, 'GameEnded', [
            'body_en' => 'Truth or Dare has ended.',
            'body_fa' => 'بازی جرأت یا حقیقت پایان یافت.',
        ]);

        $game = $game->fresh();
        $this->broadcastGameUpdate($session, $game);
        $this->events->dispatchToAllLinkedPlatforms(
            MemberEventType::GameEnded,
            $user,
            ['session_id' => $session->id, 'game_session_id' => $game->id],
        );

        return new ChatGameSessionResource($game, $user, $session);
    }

    private function advanceToPickPlayer(ChatGameSession $game, ChatSession $session): ChatGameSessionResource
    {
        $memberIds = array_filter([$session->member_one_id, $session->member_two_id]);
        $state = $game->state ?? [];
        $consecutive = $state['consecutive_picks'] ?? [];
        $maxConsecutive = $this->settings->getInt(ProductSettingKey::TruthOrDareMaxConsecutivePicks, 2);

        $eligible = [];
        foreach ($memberIds as $memberId) {
            $count = (int) ($consecutive[(string) $memberId] ?? 0);
            if ($count < $maxConsecutive) {
                $eligible[] = $memberId;
            }
        }

        if ($eligible === []) {
            $consecutive = [];
            $eligible = $memberIds;
        }

        $chosenId = $eligible[array_rand($eligible)];
        foreach ($memberIds as $memberId) {
            if ($memberId === $chosenId) {
                $consecutive[(string) $memberId] = ((int) ($consecutive[(string) $memberId] ?? 0)) + 1;
            } else {
                $consecutive[(string) $memberId] = 0;
            }
        }

        $state['active_user_id'] = $chosenId;
        $state['consecutive_picks'] = $consecutive;
        unset($state['category_code'], $state['category_id'], $state['question_id']);

        $game->update([
            'phase' => ChatGamePhase::PickCategory,
            'state' => $state,
        ]);

        $chosen = User::query()->find($chosenId);
        $name = $chosen?->display_name ?? 'Player';
        $this->postSystemMessage($session, $game, 'PlayerTurn', [
            'body_en' => "It's {$name}'s turn.",
            'body_fa' => "نوبت {$name} است.",
            'active_user_id' => $chosenId,
        ]);

        return $this->finishAction($chosen ?? User::query()->find($session->member_one_id), $session, $game->fresh());
    }

    private function advanceToPickRoles(ChatGameSession $game, ChatSession $session): ChatGameSessionResource
    {
        $memberIds = array_values(array_filter([$session->member_one_id, $session->member_two_id]));
        if (count($memberIds) < 2) {
            throw new BusinessRuleException('Invalid session.', ApiErrorCode::GameNotEligibleSession);
        }

        shuffle($memberIds);
        $askerId = $memberIds[0];
        $answererId = $memberIds[1];

        $state = $game->state ?? [];
        $state['asker_id'] = $askerId;
        $state['answerer_id'] = $answererId;

        $game->update([
            'phase' => ChatGamePhase::AskerTurn,
            'state' => $state,
        ]);

        $asker = User::query()->find($askerId);
        $answerer = User::query()->find($answererId);
        $askerName = $asker?->display_name ?? 'Player';
        $answererName = $answerer?->display_name ?? 'Player';

        $this->postSystemMessage($session, $game, 'RolesAssigned', [
            'body_en' => "{$askerName} asks, {$answererName} answers.",
            'body_fa' => "{$askerName} می‌پرسد، {$answererName} پاسخ می‌دهد.",
            'asker_id' => $askerId,
            'answerer_id' => $answererId,
        ]);

        return $this->finishAction($asker ?? User::query()->find($askerId), $session, $game->fresh());
    }

    private function finishAction(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        $this->broadcastGameUpdate($session, $game);

        return new ChatGameSessionResource($game, $user, $session);
    }

    private function postQuestionMessage(ChatSession $session, ChatGameSession $game, TruthOrDareQuestion $question): void
    {
        $this->postSystemMessage($session, $game, 'QuestionPresented', [
            'body_en' => $question->content_en,
            'body_fa' => $question->content_fa,
            'question_id' => $question->id,
        ]);
    }

    /** @param  array<string, mixed>  $data */
    private function postSystemMessage(ChatSession $session, ChatGameSession $game, string $event, array $data): void
    {
        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => $data['body_en'] ?? $data['body_fa'] ?? $event,
            'system_event' => 'Tod'.$event,
            'metadata' => array_merge($data, [
                'game_session_id' => $game->id,
                'event' => $event,
                'game_type' => GameType::TruthOrDare->value,
            ]),
            'created_at' => now(),
        ]);

        $session->update(['last_message_at' => now()]);
        $this->messageDelivery->deliver($message->id);
        $freshSession = $session->fresh(['memberOne', 'memberTwo']);
        $this->inbox->upsertForSession($freshSession, $message);
    }

    private function broadcastGameUpdate(ChatSession $session, ChatGameSession $game): void
    {
        foreach ([$session->member_one_id, $session->member_two_id] as $memberId) {
            if ($memberId === null) {
                continue;
            }
            $member = User::query()->find($memberId);
            if ($member) {
                $this->realtime->gameSessionUpdated($session, $game, $member);
            }
        }
    }

    private function dispatchGameStarted(User $user, ChatSession $session, ChatGameSession $game): void
    {
        $this->events->dispatchToAllLinkedPlatforms(
            MemberEventType::GameStarted,
            $user,
            [
                'session_id' => $session->id,
                'game_session_id' => $game->id,
                'mode' => $game->mode instanceof \BackedEnum ? $game->mode->value : (string) $game->mode,
            ],
        );
    }

    private function findActiveGame(ChatSession $session): ?ChatGameSession
    {
        return ChatGameSession::query()
            ->where('chat_session_id', $session->id)
            ->where('status', ChatGameSessionStatus::Active)
            ->where('game_type', GameType::TruthOrDare)
            ->first();
    }

    private function assertEligibleSession(User $user, ChatSession $session): void
    {
        $this->access->assertCanAccessSession($user, $session);

        if ($session->status !== ChatSessionStatus::Active) {
            throw new BusinessRuleException(
                'This chat is not active.',
                ApiErrorCode::GameNotEligibleSession,
            );
        }

        if (! in_array($session->product_line, [ChatProductLine::DirectChat, ChatProductLine::RandomMatch], true)) {
            throw new BusinessRuleException(
                'Games are only available in direct or random match chats.',
                ApiErrorCode::GameNotEligibleSession,
            );
        }

        if ($session->member_one_id === null || $session->member_two_id === null) {
            throw new BusinessRuleException(
                'This chat does not have two participants.',
                ApiErrorCode::GameNotEligibleSession,
            );
        }
    }
}
