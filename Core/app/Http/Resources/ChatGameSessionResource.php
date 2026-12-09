<?php

namespace App\Http\Resources;

use App\Enums\ChatGamePhase;
use App\Enums\GameType;
use App\Enums\TruthOrDareGameAction;
use App\Enums\TruthOrDareMode;
use App\Models\ChatGameSession;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ChatGameSession */
class ChatGameSessionResource extends JsonResource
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
        if ($this->game_type === GameType::QuizBattle) {
            return (new QuizBattleGameSessionResource($this->resource, $this->viewer, $this->chatSession))
                ->toArray($request);
        }

        $state = $this->state ?? [];
        $mode = $this->truthOrDareMode();

        return [
            'id' => $this->id,
            'chat_session_id' => $this->chat_session_id,
            'game_type' => $this->game_type->value,
            'mode' => $mode->value,
            'status' => $this->status->value,
            'phase' => $this->phase->value,
            'state' => $state,
            'started_by_id' => $this->started_by_id,
            'started_at' => $this->started_at?->toIso8601String(),
            'ended_at' => $this->ended_at?->toIso8601String(),
            'active_user_id' => $state['active_user_id'] ?? null,
            'asker_id' => $state['asker_id'] ?? null,
            'answerer_id' => $state['answerer_id'] ?? null,
            'category_code' => $state['category_code'] ?? null,
            'question_id' => $state['question_id'] ?? null,
            'allowed_actions' => $this->allowedActions($mode),
            'pinned_summary' => $this->pinnedSummary($state, $mode),
        ];
    }

    private function truthOrDareMode(): TruthOrDareMode
    {
        if ($this->mode instanceof TruthOrDareMode) {
            return $this->mode;
        }

        return TruthOrDareMode::from((string) $this->mode);
    }

    /** @return list<string> */
    private function allowedActions(TruthOrDareMode $mode): array
    {
        if (! $this->resource->isActive()) {
            return [];
        }

        $actions = [TruthOrDareGameAction::EndGame->value];

        if ($mode === TruthOrDareMode::WithModerator) {
            $activeId = $this->state['active_user_id'] ?? null;
            if ($activeId !== $this->viewer->id) {
                return $actions;
            }

            return match ($this->phase) {
                ChatGamePhase::PickCategory => array_merge($actions, [
                    TruthOrDareGameAction::ChooseCategory->value,
                ]),
                ChatGamePhase::QuestionShown => array_merge($actions, [
                    TruthOrDareGameAction::Reshuffle->value,
                    TruthOrDareGameAction::Answered->value,
                ]),
                ChatGamePhase::AwaitingContinue => array_merge($actions, [
                    TruthOrDareGameAction::Continue->value,
                ]),
                default => $actions,
            };
        }

        $askerId = $this->state['asker_id'] ?? null;
        if ($askerId !== $this->viewer->id) {
            return $actions;
        }

        return match ($this->phase) {
            ChatGamePhase::AskerTurn => array_merge($actions, [
                TruthOrDareGameAction::Continue->value,
                TruthOrDareGameAction::AiAsk->value,
            ]),
            ChatGamePhase::Discussion => array_merge($actions, [
                TruthOrDareGameAction::Continue->value,
            ]),
            default => $actions,
        };
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private function pinnedSummary(array $state, TruthOrDareMode $mode): ?string
    {
        if (! $this->resource->isActive()) {
            return null;
        }

        if ($mode === TruthOrDareMode::WithModerator) {
            return match ($this->phase) {
                ChatGamePhase::PickCategory => 'pick_category',
                ChatGamePhase::QuestionShown => 'answer_question',
                ChatGamePhase::AwaitingContinue => 'continue_turn',
                default => 'waiting',
            };
        }

        return match ($this->phase) {
            ChatGamePhase::AskerTurn => 'ask_question',
            ChatGamePhase::Discussion => 'discussion',
            default => 'waiting',
        };
    }
}
