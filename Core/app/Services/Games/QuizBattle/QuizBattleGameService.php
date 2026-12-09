<?php

namespace App\Services\Games\QuizBattle;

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
use App\Enums\QuizBattleFeedbackVote;
use App\Enums\QuizBattleGameAction;
use App\Enums\QuizBattleOutcome;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatGameSessionResource;
use App\Models\ChatGameSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\QuizBattleCategory;
use App\Models\QuizBattleQuestionFeedback;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Chat\ChatSessionAccessGuard;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Plan\PlanGateService;
use App\Services\Plan\SubscriptionRewardService;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class QuizBattleGameService
{
    public const TOTAL_ROUNDS = 6;

    public function __construct(
        private readonly ChatSessionAccessGuard $access,
        private readonly PlanGateService $planGate,
        private readonly SubscriptionRewardService $rewards,
        private readonly QuizBattleQuestionPicker $picker,
        private readonly ProductSettingsService $settings,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly ChatInboxService $inbox,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly IntegrationEventDispatcher $events,
        private readonly FeatureGateService $featureGate,
    ) {}

    public function activeGame(User $user, ChatSession $session): ?ChatGameSessionResource
    {
        $this->access->assertCanAccessSession($user, $session);
        $game = $this->findActiveGame($session);

        return $game ? new ChatGameSessionResource($game, $user, $session) : null;
    }

    public function getGame(User $user, ChatGameSession $game): ChatGameSessionResource
    {
        $session = $game->chatSession;
        $this->access->assertCanAccessSession($user, $session);

        return new ChatGameSessionResource($game, $user, $session);
    }

    /**
     * @return list<ChatGameSessionResource>
     */
    public function listForUser(User $user): array
    {
        $sessions = ChatGameSession::query()
            ->with('chatSession')
            ->where('game_type', GameType::QuizBattle)
            ->whereHas('chatSession', function ($query) use ($user): void {
                $query->where(function ($q) use ($user): void {
                    $q->where('member_one_id', $user->id)
                        ->orWhere('member_two_id', $user->id);
                });
            })
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('updated_at')
            ->limit(50)
            ->get();

        return $sessions
            ->map(fn (ChatGameSession $game): ChatGameSessionResource => new ChatGameSessionResource(
                $game,
                $user,
                $game->chatSession,
            ))
            ->all();
    }

    public function start(User $user, ChatSession $session, bool $chargeStart = true): ChatGameSessionResource
    {
        $this->featureGate->assertQuizBattleStart($user);
        if ($chargeStart) {
            $this->planGate->assertAccess($user, PlanFeatureKey::QuizBattle);
        }
        $this->assertEligibleSession($user, $session);

        if ($this->findActiveGame($session) !== null) {
            throw new BusinessRuleException(
                'A game is already active in this chat.',
                ApiErrorCode::GameAlreadyActive,
            );
        }

        return DB::transaction(function () use ($user, $session): ChatGameSessionResource {
            $memberOneId = (int) $session->member_one_id;
            $memberTwoId = (int) $session->member_two_id;
            $pickerId = random_int(0, 1) === 0 ? $memberOneId : $memberTwoId;

            $offers = $this->picker->offerCategories([]);

            $game = ChatGameSession::query()->create([
                'chat_session_id' => $session->id,
                'game_type' => GameType::QuizBattle,
                'mode' => ChatGameSession::MODE_QUIZ_BATTLE_STANDARD,
                'status' => ChatGameSessionStatus::Active,
                'phase' => ChatGamePhase::PickCategory,
                'state' => $this->initialState($memberOneId, $memberTwoId, $pickerId, $offers),
                'started_by_id' => $user->id,
                'started_at' => now(),
            ]);

            $this->postSystemMessage($session, $game, 'GameStarted', [
                'body_en' => 'Quiz Battle has started!',
                'body_fa' => 'نبرد کوییز شروع شد!',
            ]);

            $game = $game->fresh();
            $this->broadcastGameUpdate($session, $game);
            $this->dispatchToBoth($session, MemberEventType::GameStarted, [
                'session_id' => $session->id,
                'game_session_id' => $game->id,
                'game_type' => GameType::QuizBattle->value,
            ]);
            $this->notifyPicker($session, $game);

            return new ChatGameSessionResource($game, $user, $session);
        });
    }

    /** @param  array<string, mixed>  $payload */
    public function performAction(
        User $user,
        ChatSession $session,
        QuizBattleGameAction $action,
        array $payload = [],
    ): ChatGameSessionResource {
        $this->access->assertCanAccessSession($user, $session);

        $game = $this->findActiveGame($session);
        if ($game === null || $game->game_type !== GameType::QuizBattle) {
            throw new BusinessRuleException(
                'No active quiz battle in this chat.',
                ApiErrorCode::GameNotActive,
            );
        }

        return DB::transaction(function () use ($user, $session, $game, $action, $payload): ChatGameSessionResource {
            $game = ChatGameSession::query()->lockForUpdate()->findOrFail($game->id);

            return match ($action) {
                QuizBattleGameAction::PickCategory => $this->pickCategory($user, $session, $game, $payload),
                QuizBattleGameAction::RerollCategories => $this->rerollCategories($user, $session, $game),
                QuizBattleGameAction::Answer => $this->answer($user, $session, $game, $payload),
                QuizBattleGameAction::RevealAnswer => $this->revealAnswer($user, $session, $game),
                QuizBattleGameAction::RemoveTwo => $this->removeTwo($user, $session, $game),
                QuizBattleGameAction::Feedback => $this->feedback($user, $session, $game, $payload),
            };
        });
    }

    public function performActionOnGame(
        User $user,
        ChatGameSession $game,
        QuizBattleGameAction $action,
        array $payload = [],
    ): ChatGameSessionResource {
        return $this->performAction($user, $game->chatSession, $action, $payload);
    }

    /**
     * @param  list<array{id: int, slug: string, title_fa: string}>  $offers
     * @return array<string, mixed>
     */
    private function initialState(int $memberOneId, int $memberTwoId, int $pickerId, array $offers): array
    {
        $emptyPlayer = [
            'finished' => false,
            'score' => 0,
            'current_question_index' => 0,
            'answers' => [],
            'powerups' => [],
            'feedback' => [],
        ];

        return [
            'total_rounds' => self::TOTAL_ROUNDS,
            'current_round' => 1,
            'picker_user_id' => $pickerId,
            'used_category_ids' => [],
            'scores' => [
                (string) $memberOneId => 0,
                (string) $memberTwoId => 0,
            ],
            'member_ids' => [$memberOneId, $memberTwoId],
            'rounds' => [
                $this->newRoundSkeleton(1, $pickerId, $offers, $memberOneId, $memberTwoId, $emptyPlayer),
            ],
            'outcome' => null,
            'winner_user_id' => null,
            'reward_coins' => 0,
            'outcomes' => [],
        ];
    }

    /**
     * @param  list<array{id: int, slug: string, title_fa: string}>  $offers
     * @param  array<string, mixed>  $emptyPlayer
     * @return array<string, mixed>
     */
    private function newRoundSkeleton(
        int $roundNumber,
        int $pickerId,
        array $offers,
        int $memberOneId,
        int $memberTwoId,
        array $emptyPlayer,
    ): array {
        return [
            'round' => $roundNumber,
            'picker_user_id' => $pickerId,
            'offered_categories' => $offers,
            'seen_offer_ids' => array_map(fn (array $c): int => $c['id'], $offers),
            'reroll_used' => false,
            'category_id' => null,
            'category' => null,
            'questions' => [],
            'players' => [
                (string) $memberOneId => $emptyPlayer,
                (string) $memberTwoId => $emptyPlayer,
            ],
        ];
    }

    /** @param  array<string, mixed>  $payload */
    private function pickCategory(
        User $user,
        ChatSession $session,
        ChatGameSession $game,
        array $payload,
    ): ChatGameSessionResource {
        $this->assertPhase($game, ChatGamePhase::PickCategory);
        $state = $game->state ?? [];
        if (($state['picker_user_id'] ?? null) !== $user->id) {
            throw new BusinessRuleException('Not your turn to pick a category.', ApiErrorCode::GameInvalidAction);
        }

        $categoryId = (int) ($payload['category_id'] ?? 0);
        $round = $this->currentRound($state);
        $offeredIds = array_map(fn (array $c): int => (int) $c['id'], $round['offered_categories'] ?? []);
        if (! in_array($categoryId, $offeredIds, true)) {
            throw new BusinessRuleException('Invalid category selection.', ApiErrorCode::GameInvalidCategory);
        }

        $category = QuizBattleCategory::query()->where('id', $categoryId)->where('is_active', true)->first();
        if ($category === null) {
            throw new BusinessRuleException('Invalid category selection.', ApiErrorCode::GameInvalidCategory);
        }

        $questions = $this->picker->pickQuestions($categoryId);
        $round['category_id'] = $category->id;
        $round['category'] = [
            'id' => $category->id,
            'slug' => $category->slug,
            'title_fa' => $category->title_fa,
        ];
        $round['questions'] = $questions;
        $state = $this->putCurrentRound($state, $round);
        $state['used_category_ids'] = array_values(array_unique(array_merge(
            $state['used_category_ids'] ?? [],
            [$category->id],
        )));

        $game->phase = ChatGamePhase::Answering;
        $game->state = $state;
        $game->save();

        $this->postSystemMessage($session, $game, 'CategoryPicked', [
            'body_en' => "Category: {$category->title_fa}",
            'body_fa' => "دسته‌بندی: {$category->title_fa}",
            'category_id' => $category->id,
        ]);

        $this->notifyAnswerTurn($session, $game, $user->id);

        return $this->finishAction($user, $session, $game->fresh());
    }

    private function rerollCategories(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        $this->assertPhase($game, ChatGamePhase::PickCategory);
        $state = $game->state ?? [];
        if (($state['picker_user_id'] ?? null) !== $user->id) {
            throw new BusinessRuleException('Not your turn to reroll.', ApiErrorCode::GameInvalidAction);
        }

        $round = $this->currentRound($state);
        if ($round['reroll_used'] ?? false) {
            throw new BusinessRuleException('Category reroll already used.', ApiErrorCode::GameInvalidAction);
        }

        $this->planGate->assertAccess($user, PlanFeatureKey::QuizBattle);

        $seen = array_map('intval', $round['seen_offer_ids'] ?? []);
        $used = array_map('intval', $state['used_category_ids'] ?? []);
        $offers = $this->picker->offerCategories($used, $seen);
        $round['offered_categories'] = $offers;
        $round['seen_offer_ids'] = array_values(array_unique(array_merge(
            $seen,
            array_map(fn (array $c): int => $c['id'], $offers),
        )));
        $round['reroll_used'] = true;
        $state = $this->putCurrentRound($state, $round);

        $game->state = $state;
        $game->save();

        return $this->finishAction($user, $session, $game->fresh());
    }

    /** @param  array<string, mixed>  $payload */
    private function answer(
        User $user,
        ChatSession $session,
        ChatGameSession $game,
        array $payload,
    ): ChatGameSessionResource {
        $this->assertPhase($game, ChatGamePhase::Answering);
        $state = $game->state ?? [];
        $round = $this->currentRound($state);
        $playerKey = (string) $user->id;
        $player = $round['players'][$playerKey] ?? null;
        if (! is_array($player)) {
            throw new BusinessRuleException('Player state missing.', ApiErrorCode::GameInvalidAction);
        }

        if (($player['finished'] ?? false) === true) {
            throw new BusinessRuleException('You already finished this round.', ApiErrorCode::GameInvalidAction);
        }

        $questionIndex = (int) ($player['current_question_index'] ?? 0);
        $questions = $round['questions'] ?? [];
        if (! isset($questions[$questionIndex])) {
            throw new BusinessRuleException('No active question.', ApiErrorCode::GameInvalidAction);
        }

        if (isset($player['answers'][(string) $questionIndex])) {
            throw new BusinessRuleException('Question already answered.', ApiErrorCode::GameInvalidAction);
        }

        $optionKey = (string) ($payload['option_key'] ?? '');
        $question = $questions[$questionIndex];
        $options = $question['options'] ?? [];
        if (! is_array($options) || ! array_key_exists($optionKey, $options)) {
            // Also accept if options are list of {key,label}
            $validKeys = $this->optionKeys($options);
            if (! in_array($optionKey, $validKeys, true)) {
                throw new BusinessRuleException('Invalid answer option.', ApiErrorCode::GameInvalidAction);
            }
        }

        $correctKey = (string) $question['correct_option_key'];
        $isCorrect = $optionKey === $correctKey;
        $player['answers'][(string) $questionIndex] = [
            'option_key' => $optionKey,
            'correct' => $isCorrect,
            'correct_option_key' => $correctKey,
            'answered_at' => now()->toIso8601String(),
        ];
        if ($isCorrect) {
            $player['score'] = (int) ($player['score'] ?? 0) + 1;
            $state['scores'][$playerKey] = (int) ($state['scores'][$playerKey] ?? 0) + 1;
        }

        // Advance only after feedback is submitted (client must call feedback).
        $awaitingFeedback = ! isset($player['feedback'][(string) $questionIndex]);
        $player['awaiting_feedback'] = $awaitingFeedback;
        $round['players'][$playerKey] = $player;
        $state = $this->putCurrentRound($state, $round);

        $game->state = $state;
        $game->save();

        return $this->finishAction($user, $session, $game->fresh());
    }

    /** @param  array<string, mixed>  $payload */
    private function feedback(
        User $user,
        ChatSession $session,
        ChatGameSession $game,
        array $payload,
    ): ChatGameSessionResource {
        $this->assertPhase($game, ChatGamePhase::Answering);
        $state = $game->state ?? [];
        $round = $this->currentRound($state);
        $playerKey = (string) $user->id;
        $player = $round['players'][$playerKey] ?? null;
        if (! is_array($player)) {
            throw new BusinessRuleException('Player state missing.', ApiErrorCode::GameInvalidAction);
        }

        $questionIndex = (int) ($player['current_question_index'] ?? 0);
        if (! isset($player['answers'][(string) $questionIndex])) {
            throw new BusinessRuleException('Answer the question before feedback.', ApiErrorCode::GameInvalidAction);
        }

        $vote = QuizBattleFeedbackVote::tryFrom((string) ($payload['vote'] ?? ''));
        if ($vote === null) {
            throw new BusinessRuleException('Invalid feedback vote.', ApiErrorCode::GameInvalidAction);
        }

        $questionId = (int) ($round['questions'][$questionIndex]['id'] ?? 0);
        QuizBattleQuestionFeedback::query()->updateOrCreate(
            [
                'question_id' => $questionId,
                'user_id' => $user->id,
                'game_session_id' => $game->id,
            ],
            ['vote' => $vote],
        );

        $player['feedback'][(string) $questionIndex] = $vote->value;
        $player['awaiting_feedback'] = false;

        $nextIndex = $questionIndex + 1;
        if ($nextIndex >= count($round['questions'] ?? [])) {
            $player['finished'] = true;
            $player['current_question_index'] = $questionIndex;
        } else {
            $player['current_question_index'] = $nextIndex;
        }

        $round['players'][$playerKey] = $player;
        $state = $this->putCurrentRound($state, $round);

        $bothFinished = $this->bothPlayersFinished($round);
        if ($bothFinished) {
            $this->advanceAfterRound($session, $game, $state, $user);
        } else {
            $game->state = $state;
            $game->save();
            if ($player['finished'] ?? false) {
                $this->notifyWaitingOpponent($session, $game, $user->id);
            }
        }

        return $this->finishAction($user, $session, $game->fresh());
    }

    private function revealAnswer(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        return $this->usePowerup($user, $session, $game, 'reveal_used', function (array &$player, array $question): void {
            $player['revealed_option_key'] = $question['correct_option_key'];
        });
    }

    private function removeTwo(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        return $this->usePowerup($user, $session, $game, 'remove_two_used', function (array &$player, array $question): void {
            $keys = $this->optionKeys($question['options'] ?? []);
            $correct = (string) $question['correct_option_key'];
            $wrong = array_values(array_filter($keys, fn (string $key): bool => $key !== $correct));
            shuffle($wrong);
            $player['removed_option_keys'] = array_slice($wrong, 0, 2);
        });
    }

    /**
     * @param  callable(array<string, mixed>, array<string, mixed>): void  $apply
     */
    private function usePowerup(
        User $user,
        ChatSession $session,
        ChatGameSession $game,
        string $flag,
        callable $apply,
    ): ChatGameSessionResource {
        $this->assertPhase($game, ChatGamePhase::Answering);
        $state = $game->state ?? [];
        $round = $this->currentRound($state);
        $playerKey = (string) $user->id;
        $player = $round['players'][$playerKey] ?? null;
        if (! is_array($player)) {
            throw new BusinessRuleException('Player state missing.', ApiErrorCode::GameInvalidAction);
        }
        $qIndex = (int) ($player['current_question_index'] ?? 0);

        if (($player['finished'] ?? false) || isset($player['answers'][(string) $qIndex])) {
            throw new BusinessRuleException('Power-up not available.', ApiErrorCode::GameInvalidAction);
        }

        $powerups = $player['powerups'][(string) $qIndex] ?? [];
        if ($powerups[$flag] ?? false) {
            throw new BusinessRuleException('Power-up already used.', ApiErrorCode::GameInvalidAction);
        }

        $this->planGate->assertAccess($user, PlanFeatureKey::QuizBattle);

        $question = $round['questions'][$qIndex];
        $apply($player, $question);
        $powerups[$flag] = true;
        $player['powerups'][(string) $qIndex] = $powerups;
        $round['players'][$playerKey] = $player;
        $state = $this->putCurrentRound($state, $round);

        $game->state = $state;
        $game->save();

        return $this->finishAction($user, $session, $game->fresh());
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function advanceAfterRound(
        ChatSession $session,
        ChatGameSession $game,
        array &$state,
        User $actor,
    ): void {
        $currentRoundNumber = (int) ($state['current_round'] ?? 1);
        if ($currentRoundNumber >= self::TOTAL_ROUNDS) {
            $this->finalizeGame($session, $game, $state);

            return;
        }

        $memberIds = array_map('intval', $state['member_ids'] ?? []);
        $previousPicker = (int) ($state['picker_user_id'] ?? $memberIds[0]);
        $nextPicker = $memberIds[0] === $previousPicker ? $memberIds[1] : $memberIds[0];
        $used = array_map('intval', $state['used_category_ids'] ?? []);
        $offers = $this->picker->offerCategories($used);
        $emptyPlayer = [
            'finished' => false,
            'score' => 0,
            'current_question_index' => 0,
            'answers' => [],
            'powerups' => [],
            'feedback' => [],
        ];

        $state['current_round'] = $currentRoundNumber + 1;
        $state['picker_user_id'] = $nextPicker;
        $state['rounds'][] = $this->newRoundSkeleton(
            $state['current_round'],
            $nextPicker,
            $offers,
            $memberIds[0],
            $memberIds[1],
            $emptyPlayer,
        );

        $game->phase = ChatGamePhase::PickCategory;
        $game->state = $state;
        $game->save();

        $this->notifyPicker($session, $game->fresh());
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function finalizeGame(ChatSession $session, ChatGameSession $game, array &$state): void
    {
        $scores = $state['scores'] ?? [];
        $memberIds = array_map('intval', $state['member_ids'] ?? []);
        $a = (string) $memberIds[0];
        $b = (string) $memberIds[1];
        $scoreA = (int) ($scores[$a] ?? 0);
        $scoreB = (int) ($scores[$b] ?? 0);

        $winnerId = null;
        $outcome = 'draw';
        if ($scoreA > $scoreB) {
            $winnerId = (int) $a;
            $outcome = 'win';
        } elseif ($scoreB > $scoreA) {
            $winnerId = (int) $b;
            $outcome = 'win';
        }

        $rewardDays = 0;
        if ($winnerId !== null) {
            $winner = User::query()->findOrFail($winnerId);
            $this->rewards->grantQuizBattleWinner($winner);
            $rewardDays = 1;
        }

        $state['outcome'] = $outcome === 'draw' ? QuizBattleOutcome::Draw->value : 'completed';
        $state['winner_user_id'] = $winnerId;
        $state['reward_plan_days'] = $rewardDays;
        $state['outcomes'] = [
            $a => $winnerId === null ? QuizBattleOutcome::Draw->value : ((int) $a === $winnerId ? QuizBattleOutcome::Win->value : QuizBattleOutcome::Lose->value),
            $b => $winnerId === null ? QuizBattleOutcome::Draw->value : ((int) $b === $winnerId ? QuizBattleOutcome::Win->value : QuizBattleOutcome::Lose->value),
        ];

        $game->status = ChatGameSessionStatus::Ended;
        $game->phase = ChatGamePhase::Ended;
        $game->ended_at = now();
        $game->state = $state;
        $game->save();

        $this->postSystemMessage($session, $game, 'GameEnded', [
            'body_en' => $winnerId === null ? 'Quiz Battle ended in a draw.' : 'Quiz Battle finished!',
            'body_fa' => $winnerId === null ? 'نبرد کوییز مساوی تمام شد.' : 'نبرد کوییز تمام شد!',
            'winner_user_id' => $winnerId,
            'reward_plan_days' => $rewardDays,
            'scores' => $scores,
        ]);

        if ($session->product_line === ChatProductLine::Game) {
            $fa = (string) $this->settings->get(
                ProductSettingKey::QuizBattleEndCtaMessageFa,
                'اگه از هم خوشتون اومد می‌تونید همدیگه رو لایک کنید یا پیام مستقیم بدید.',
            );
            $en = (string) $this->settings->get(
                ProductSettingKey::QuizBattleEndCtaMessageEn,
                'If you liked each other, send a like or a direct message to keep chatting.',
            );
            $this->postSystemMessage($session, $game, 'EndCta', [
                'body_en' => $en,
                'body_fa' => $fa,
            ]);

            $session->update([
                'status' => ChatSessionStatus::Ended,
                'ended_at' => now(),
            ]);
        }

        foreach ($memberIds as $memberId) {
            $member = User::query()->find($memberId);
            if ($member === null) {
                continue;
            }
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::GameEnded, $member, [
                'session_id' => $session->id,
                'game_session_id' => $game->id,
                'game_type' => GameType::QuizBattle->value,
                'outcome' => $state['outcomes'][(string) $memberId] ?? QuizBattleOutcome::Draw->value,
                'winner_user_id' => $winnerId,
                'reward_coins' => ((int) $memberId === $winnerId) ? $reward : 0,
                'scores' => $scores,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $round
     */
    private function bothPlayersFinished(array $round): bool
    {
        foreach ($round['players'] ?? [] as $player) {
            if (! ($player['finished'] ?? false)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function currentRound(array $state): array
    {
        $index = (int) ($state['current_round'] ?? 1) - 1;
        if (! isset($state['rounds'][$index]) || ! is_array($state['rounds'][$index])) {
            throw new BusinessRuleException('Round state missing.', ApiErrorCode::GameInvalidAction);
        }

        return $state['rounds'][$index];
    }

    /**
     * @param  array<string, mixed>  $state
     * @param  array<string, mixed>  $round
     * @return array<string, mixed>
     */
    private function putCurrentRound(array $state, array $round): array
    {
        $index = (int) ($state['current_round'] ?? 1) - 1;
        $state['rounds'][$index] = $round;

        return $state;
    }

    /** @param  array<mixed>  $options */
    private function optionKeys(array $options): array
    {
        if ($options === []) {
            return [];
        }

        if (array_is_list($options)) {
            return array_map(
                fn ($opt): string => is_array($opt) ? (string) ($opt['key'] ?? '') : (string) $opt,
                $options,
            );
        }

        return array_map('strval', array_keys($options));
    }

    private function assertPhase(ChatGameSession $game, ChatGamePhase $phase): void
    {
        if ($game->phase !== $phase) {
            throw new BusinessRuleException('Invalid game phase for this action.', ApiErrorCode::GameInvalidAction);
        }
    }

    private function finishAction(User $user, ChatSession $session, ChatGameSession $game): ChatGameSessionResource
    {
        $this->broadcastGameUpdate($session, $game);

        return new ChatGameSessionResource($game, $user, $session);
    }

    /** @param  array<string, mixed>  $data */
    private function postSystemMessage(ChatSession $session, ChatGameSession $game, string $event, array $data): void
    {
        $message = ChatMessage::query()->create([
            'session_id' => $session->id,
            'sender_id' => null,
            'content_type' => MessageContentType::System,
            'body' => $data['body_en'] ?? $data['body_fa'] ?? $event,
            'system_event' => 'Qb'.$event,
            'metadata' => array_merge($data, [
                'game_session_id' => $game->id,
                'event' => $event,
                'game_type' => GameType::QuizBattle->value,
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

    /** @param  array<string, mixed>  $payload */
    private function dispatchToBoth(ChatSession $session, MemberEventType $type, array $payload): void
    {
        foreach ([$session->member_one_id, $session->member_two_id] as $memberId) {
            if ($memberId === null) {
                continue;
            }
            $member = User::query()->find($memberId);
            if ($member) {
                $this->events->dispatchToAllLinkedPlatforms($type, $member, $payload);
            }
        }
    }

    private function notifyPicker(ChatSession $session, ChatGameSession $game): void
    {
        $pickerId = (int) (($game->state ?? [])['picker_user_id'] ?? 0);
        $picker = User::query()->find($pickerId);
        if ($picker === null) {
            return;
        }

        $this->events->dispatchToAllLinkedPlatforms(MemberEventType::QuizBattleYourTurnToPickCategory, $picker, [
            'session_id' => $session->id,
            'game_session_id' => $game->id,
            'round' => ($game->state ?? [])['current_round'] ?? 1,
        ]);
    }

    private function notifyAnswerTurn(ChatSession $session, ChatGameSession $game, int $pickerId): void
    {
        foreach ([$session->member_one_id, $session->member_two_id] as $memberId) {
            if ($memberId === null || (int) $memberId === $pickerId) {
                continue;
            }
            $member = User::query()->find($memberId);
            if ($member) {
                $this->events->dispatchToAllLinkedPlatforms(MemberEventType::QuizBattleYourTurnToAnswer, $member, [
                    'session_id' => $session->id,
                    'game_session_id' => $game->id,
                    'round' => ($game->state ?? [])['current_round'] ?? 1,
                ]);
            }
        }
    }

    private function notifyWaitingOpponent(ChatSession $session, ChatGameSession $game, int $finishedUserId): void
    {
        foreach ([$session->member_one_id, $session->member_two_id] as $memberId) {
            if ($memberId === null || (int) $memberId === $finishedUserId) {
                continue;
            }
            $member = User::query()->find($memberId);
            if ($member) {
                $this->events->dispatchToAllLinkedPlatforms(MemberEventType::QuizBattleYourTurnToAnswer, $member, [
                    'session_id' => $session->id,
                    'game_session_id' => $game->id,
                    'round' => ($game->state ?? [])['current_round'] ?? 1,
                    'opponent_finished' => true,
                ]);
            }
        }
    }

    private function findActiveGame(ChatSession $session): ?ChatGameSession
    {
        return ChatGameSession::query()
            ->where('chat_session_id', $session->id)
            ->where('status', ChatGameSessionStatus::Active)
            ->where('game_type', GameType::QuizBattle)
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

        if (! in_array($session->product_line, [
            ChatProductLine::DirectChat,
            ChatProductLine::RandomMatch,
            ChatProductLine::Game,
        ], true)) {
            throw new BusinessRuleException(
                'Quiz Battle is only available in direct, random match, or game chats.',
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
