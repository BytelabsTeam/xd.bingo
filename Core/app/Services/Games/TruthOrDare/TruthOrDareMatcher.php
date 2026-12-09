<?php

namespace App\Services\Games\TruthOrDare;

use App\Enums\MemberEventType;
use App\Enums\TruthOrDareMode;
use App\Enums\TruthOrDareQueueStatus;
use App\Models\TruthOrDareQueueEntry;
use App\Models\User;
use App\Services\DirectChat\DirectMessageSessionResolver;
use App\Services\Features\FeatureGateService;
use App\Services\Games\TruthOrDare\TruthOrDareMatchService;
use App\Services\Integration\IntegrationEventDispatcher;
use Illuminate\Support\Facades\DB;

class TruthOrDareMatcher
{
    public function __construct(
        private readonly RedisTruthOrDareQueueEngine $queueEngine,
        private readonly TruthOrDareGameService $gameService,
        private readonly TruthOrDareMatchService $matchService,
        private readonly DirectMessageSessionResolver $sessionResolver,
        private readonly IntegrationEventDispatcher $events,
        private readonly FeatureGateService $featureGate,
    ) {}

    public function process(): void
    {
        $entries = TruthOrDareQueueEntry::query()
            ->with('user')
            ->where('status', TruthOrDareQueueStatus::Searching)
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

            if (! $this->featureGate->canFormTruthOrDareMatch($entry->user, $partner->user)) {
                continue;
            }

            $this->createMatch($entry, $partner);
            $matched[$entry->id] = true;
            $matched[$partner->id] = true;
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<int, TruthOrDareQueueEntry>  $entries
     * @param  array<int, bool>  $matched
     */
    private function findPartner(
        TruthOrDareQueueEntry $entry,
        $entries,
        array $matched,
    ): ?TruthOrDareQueueEntry {
        foreach ($entries as $candidate) {
            if ($candidate->id === $entry->id || isset($matched[$candidate->id])) {
                continue;
            }

            if ($candidate->user_id === $entry->user_id) {
                continue;
            }

            if ($candidate->mode !== $entry->mode) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    private function createMatch(TruthOrDareQueueEntry $a, TruthOrDareQueueEntry $b): void
    {
        $userA = User::query()->find($a->user_id);
        $userB = User::query()->find($b->user_id);

        if ($userA === null || $userB === null) {
            return;
        }

        DB::transaction(function () use ($a, $b, $userA, $userB): void {
            $session = $this->sessionResolver->resolveOrCreateSession($userA, $userB, $userA, false, false);

            $a->update([
                'status' => TruthOrDareQueueStatus::Matched,
                'matched_session_id' => $session->id,
                'matched_user_id' => $userB->id,
            ]);
            $b->update([
                'status' => TruthOrDareQueueStatus::Matched,
                'matched_session_id' => $session->id,
                'matched_user_id' => $userA->id,
            ]);

            $this->queueEngine->dequeue($a->user_id);
            $this->queueEngine->dequeue($b->user_id);

            $this->gameService->start($userA, $session, $a->mode, chargeStart: false);

            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::TruthOrDareMatchFound, $userA, [
                'session_id' => $session->id,
                'partner_user_id' => $userB->id,
                'mode' => $a->mode->value,
            ]);
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::TruthOrDareMatchFound, $userB, [
                'session_id' => $session->id,
                'partner_user_id' => $userA->id,
                'mode' => $a->mode->value,
            ]);
        });

        $this->matchService->refreshStatus($userA);
        $this->matchService->refreshStatus($userB);
    }
}
