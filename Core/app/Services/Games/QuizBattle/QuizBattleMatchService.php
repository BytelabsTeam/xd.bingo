<?php

namespace App\Services\Games\QuizBattle;

use App\Enums\Gender;
use App\Enums\PlanFeatureKey;
use App\Enums\QuizBattleQueueStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\QuizBattleMatchStatusResource;
use App\Jobs\ProcessQuizBattleQueueJob;
use App\Models\QuizBattleQueueEntry;
use App\Models\User;
use App\Services\Features\FeatureGateService;
use App\Services\Plan\PlanGateService;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class QuizBattleMatchService
{
    public function __construct(
        private readonly FeatureGateService $featureGate,
        private readonly PlanGateService $planGate,
        private readonly RedisQuizBattleQueueEngine $queueEngine,
        private readonly MemberRealtimeBroadcaster $realtime,
    ) {}

    public function joinQueue(User $user, Gender $opponentGender): QuizBattleMatchStatusResource
    {
        $this->featureGate->assertQuizBattleStart($user);
        $this->planGate->assertAccess($user, PlanFeatureKey::QuizBattle);

        if ($user->gender === null) {
            throw new BusinessRuleException(
                'Set your gender before joining Quiz Battle queue.',
                ApiErrorCode::GameNotEligibleSession,
            );
        }

        if (! in_array($opponentGender, [Gender::Male, Gender::Female], true)) {
            throw new BusinessRuleException(
                'Opponent gender must be Male or Female.',
                ApiErrorCode::GameInvalidAction,
            );
        }

        $existing = QuizBattleQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', QuizBattleQueueStatus::Searching)
            ->first();

        if ($existing !== null) {
            throw new BusinessRuleException(
                'Already searching for a Quiz Battle opponent.',
                ApiErrorCode::GameAlreadyInQueue,
            );
        }

        return DB::transaction(function () use ($user, $opponentGender): QuizBattleMatchStatusResource {
            $entry = QuizBattleQueueEntry::query()->create([
                'user_id' => $user->id,
                'opponent_gender' => $opponentGender,
                'status' => QuizBattleQueueStatus::Searching,
                'join_cost_coins' => 0,
                'joined_at' => now(),
            ]);

            $this->queueEngine->enqueue($entry);
            ProcessQuizBattleQueueJob::dispatch();

            return $this->publishStatus($user);
        });
    }

    public function leaveQueue(User $user): QuizBattleMatchStatusResource
    {
        $entry = QuizBattleQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', QuizBattleQueueStatus::Searching)
            ->first();

        if ($entry !== null) {
            $entry->update([
                'status' => QuizBattleQueueStatus::Cancelled,
                'left_at' => now(),
            ]);
            $this->queueEngine->dequeue($user->id);
        }

        return $this->publishStatus($user);
    }

    public function status(User $user): QuizBattleMatchStatusResource
    {
        return $this->statusResource($user);
    }

    public function refreshStatus(User $user): void
    {
        $this->publishStatus($user);
    }

    private function publishStatus(User $user): QuizBattleMatchStatusResource
    {
        $resource = $this->statusResource($user);
        $this->realtime->quizBattleMatchStatus($user, $resource->resolve());

        return $resource;
    }

    private function statusResource(User $user): QuizBattleMatchStatusResource
    {
        $searching = QuizBattleQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', QuizBattleQueueStatus::Searching)
            ->first();

        if ($searching !== null) {
            return new QuizBattleMatchStatusResource([
                'status' => 'searching',
                'opponent_gender' => $searching->opponent_gender->value,
                'joined_at' => $searching->joined_at?->toIso8601String(),
                'session_id' => null,
                'game_session_id' => null,
                'partner_user_id' => null,
            ]);
        }

        $matched = QuizBattleQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', QuizBattleQueueStatus::Matched)
            ->orderByDesc('id')
            ->first();

        if ($matched !== null) {
            return new QuizBattleMatchStatusResource([
                'status' => 'matched',
                'opponent_gender' => $matched->opponent_gender->value,
                'joined_at' => $matched->joined_at?->toIso8601String(),
                'session_id' => $matched->matched_session_id,
                'game_session_id' => $matched->matched_game_session_id,
                'partner_user_id' => $matched->matched_user_id,
            ]);
        }

        return new QuizBattleMatchStatusResource([
            'status' => 'none',
            'opponent_gender' => null,
            'joined_at' => null,
            'session_id' => null,
            'game_session_id' => null,
            'partner_user_id' => null,
        ]);
    }
}
