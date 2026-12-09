<?php

namespace App\Http\Resources;

use App\Enums\ChatGamePhase;
use App\Enums\ChatProductLine;
use App\Enums\QuizBattleGameAction;
use App\Models\ChatGameSession;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Games\QuizBattle\QuizBattleStateRedactor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChatGameSession */
class QuizBattleGameSessionResource extends JsonResource
{
    public function __construct(
        $resource,
        private readonly User $viewer,
        private readonly ChatSession $chatSession,
    ) {
        parent::__construct($resource);
    }

    public function toArray(Request $request): array
    {
        $redactor = app(QuizBattleStateRedactor::class);
        $state = $redactor->forViewer($this->state ?? [], $this->viewer->id);

        $opponent = $this->chatSession->partnerOf($this->viewer);

        return [
            'id' => $this->id,
            'chat_session_id' => $this->chat_session_id,
            'game_type' => $this->game_type->value,
            'mode' => (string) $this->mode,
            'status' => $this->status->value,
            'phase' => $this->phase->value,
            'state' => $state,
            'started_by_id' => $this->started_by_id,
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'product_line' => $this->chatSession->product_line->value,
            'stops_chat_on_end' => $this->chatSession->product_line === ChatProductLine::Game,
            'member_one_id' => $this->chatSession->member_one_id,
            'member_two_id' => $this->chatSession->member_two_id,
            'current_round' => $state['current_round'] ?? 1,
            'total_rounds' => $state['total_rounds'] ?? 6,
            'picker_user_id' => $state['picker_user_id'] ?? null,
            'your_total_score' => $state['scores'][(string) $this->viewer->id] ?? 0,
            'opponent_total_score' => $this->opponentTotal($state),
            'outcome_for_viewer' => $state['outcomes'][(string) $this->viewer->id] ?? null,
            'allowed_actions' => $this->allowedActions($state),
            'pinned_summary' => $this->pinnedSummary($state),
            // Duel board always shows real identities (independent of chat reveal).
            'you' => $this->playerCard($this->viewer),
            'opponent' => $opponent ? $this->playerCard($opponent) : null,
        ];
    }

    /**
     * @return array{id: int, display_name: ?string, avatar_url: ?string}
     */
    private function playerCard(User $user): array
    {
        return [
            'id' => $user->id,
            'display_name' => $user->display_name,
            'avatar_url' => $user->avatar_path ? asset('storage/'.$user->avatar_path) : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function opponentTotal(array $state): ?int
    {
        $viewerId = (string) $this->viewer->id;
        $scores = $state['scores'] ?? [];
        foreach ($scores as $userId => $score) {
            if ((string) $userId !== $viewerId) {
                return (int) $score;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return list<string>
     */
    private function allowedActions(array $state): array
    {
        if (! $this->resource->isActive()) {
            return [];
        }

        $viewerId = $this->viewer->id;
        $phase = $this->phase;
        $actions = [];

        if ($phase === ChatGamePhase::PickCategory) {
            if (($state['picker_user_id'] ?? null) === $viewerId) {
                $actions[] = QuizBattleGameAction::PickCategory->value;
                $round = $this->currentRound($state);
                if (! ($round['reroll_used'] ?? false)) {
                    $actions[] = QuizBattleGameAction::RerollCategories->value;
                }
            }

            return $actions;
        }

        if ($phase === ChatGamePhase::Answering) {
            $round = $this->currentRound($state);
            $player = $round['players'][(string) $viewerId] ?? null;
            if (! is_array($player)) {
                return $actions;
            }

            if (! ($player['finished'] ?? false)) {
                $actions[] = QuizBattleGameAction::Answer->value;
                $actions[] = QuizBattleGameAction::Feedback->value;
                $qIndex = (int) ($player['current_question_index'] ?? 0);
                $answers = $player['answers'] ?? [];
                $currentAnswer = $answers[(string) $qIndex] ?? null;
                if ($currentAnswer === null) {
                    $powerups = $player['powerups'][$qIndex] ?? $player['powerups'][(string) $qIndex] ?? [];
                    if (! ($powerups['reveal_used'] ?? false)) {
                        $actions[] = QuizBattleGameAction::RevealAnswer->value;
                    }
                    if (! ($powerups['remove_two_used'] ?? false)) {
                        $actions[] = QuizBattleGameAction::RemoveTwo->value;
                    }
                }
            }

            return $actions;
        }

        return $actions;
    }

    /**
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    private function currentRound(array $state): array
    {
        $index = (int) ($state['current_round'] ?? 1) - 1;
        $rounds = $state['rounds'] ?? [];

        return is_array($rounds[$index] ?? null) ? $rounds[$index] : [];
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function pinnedSummary(array $state): ?string
    {
        if (! $this->resource->isActive()) {
            return $state['outcome'] ?? 'ended';
        }

        return match ($this->phase) {
            ChatGamePhase::PickCategory => 'pick_category',
            ChatGamePhase::Answering => 'answering',
            ChatGamePhase::BetweenRounds => 'between_rounds',
            default => 'waiting',
        };
    }
}
