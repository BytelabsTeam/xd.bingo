<?php

namespace App\Services\Games\QuizBattle;

use App\Enums\MemberEventType;
use App\Enums\QuizBattleQueueStatus;
use App\Models\QuizBattleQueueEntry;
use App\Models\User;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class QuizBattleMatcher
{
    public function __construct(
        private readonly RedisQuizBattleQueueEngine $queueEngine,
        private readonly QuizBattleGameService $gameService,
        private readonly QuizBattleMatchService $matchService,
        private readonly QuizBattleChatSessionFactory $sessionFactory,
        private readonly IntegrationEventDispatcher $events,
        private readonly FeatureGateService $featureGate,
    ) {}

    public function process(): void
    {
        $entries = QuizBattleQueueEntry::query()
            ->with('user')
            ->where('status', QuizBattleQueueStatus::Searching)
            ->orderBy('joined_at')
            ->get();

        $matched = [];

        foreach ($entries as $entry) {
            if (isset($matched[$entry->id])) {
                continue;
            }

            $partner = $this->findPartner($entry, $entries, $matched);
            if ($partner === null) {
                continue;
            }

            if (! $this->featureGate->canFormQuizBattleMatch($entry->user, $partner->user)) {
                continue;
            }

            try {
                $this->createMatch($entry, $partner);
                $matched[$entry->id] = true;
                $matched[$partner->id] = true;
            } catch (Throwable $e) {
                Log::warning('Quiz Battle match create failed', [
                    'entry_id' => $entry->id,
                    'partner_entry_id' => $partner->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, QuizBattleQueueEntry>  $entries
     * @param  array<int, bool>  $matched
     */
    private function findPartner(
        QuizBattleQueueEntry $entry,
        $entries,
        array $matched,
    ): ?QuizBattleQueueEntry {
        $userGender = $entry->user?->gender;
        if ($userGender === null) {
            return null;
        }

        foreach ($entries as $candidate) {
            if ($candidate->id === $entry->id || isset($matched[$candidate->id])) {
                continue;
            }

            if ($candidate->user_id === $entry->user_id) {
                continue;
            }

            $candidateGender = $candidate->user?->gender;
            if ($candidateGender === null) {
                continue;
            }

            // Entry wants candidate's gender; candidate wants entry's gender.
            if ($entry->opponent_gender !== $candidateGender) {
                continue;
            }

            if ($candidate->opponent_gender !== $userGender) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    private function createMatch(QuizBattleQueueEntry $a, QuizBattleQueueEntry $b): void
    {
        $userA = User::query()->find($a->user_id);
        $userB = User::query()->find($b->user_id);

        if ($userA === null || $userB === null) {
            return;
        }

        DB::transaction(function () use ($a, $b, $userA, $userB): void {
            $session = $this->sessionFactory->resolveForMatch($userA, $userB);
            $resource = $this->gameService->start($userA, $session, chargeStart: false);
            $gameSessionId = (int) $resource->resource->id;

            $a->update([
                'status' => QuizBattleQueueStatus::Matched,
                'matched_session_id' => $session->id,
                'matched_user_id' => $userB->id,
                'matched_game_session_id' => $gameSessionId,
            ]);
            $b->update([
                'status' => QuizBattleQueueStatus::Matched,
                'matched_session_id' => $session->id,
                'matched_user_id' => $userA->id,
                'matched_game_session_id' => $gameSessionId,
            ]);

            $this->queueEngine->dequeue($a->user_id);
            $this->queueEngine->dequeue($b->user_id);

            $payloadBase = [
                'session_id' => $session->id,
                'game_session_id' => $gameSessionId,
                'game_type' => 'quiz_battle',
            ];

            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::QuizBattleMatchFound, $userA, [
                ...$payloadBase,
                'partner_user_id' => $userB->id,
            ]);
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::QuizBattleMatchFound, $userB, [
                ...$payloadBase,
                'partner_user_id' => $userA->id,
            ]);
        });

        $this->matchService->refreshStatus($userA);
        $this->matchService->refreshStatus($userB);
    }
}
