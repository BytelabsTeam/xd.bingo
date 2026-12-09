<?php

namespace App\Services\Games\TruthOrDare;

use App\Enums\PlanFeatureKey;
use App\Enums\TruthOrDareMode;
use App\Enums\TruthOrDareQueueStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\TruthOrDareMatchStatusResource;
use App\Jobs\ProcessTruthOrDareQueueJob;
use App\Models\TruthOrDareQueueEntry;
use App\Models\User;
use App\Services\Features\FeatureGateService;
use App\Services\Plan\PlanGateService;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class TruthOrDareMatchService
{
    public function __construct(
        private readonly RedisTruthOrDareQueueEngine $queueEngine,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly FeatureGateService $featureGate,
        private readonly PlanGateService $planGate,
    ) {}

    public function joinQueue(User $user, TruthOrDareMode $mode): TruthOrDareMatchStatusResource
    {
        $this->featureGate->assertTruthOrDareStart($user);
        $this->planGate->assertAccess($user, PlanFeatureKey::TruthOrDare);

        if ($this->hasSearchingEntry($user)) {
            throw new BusinessRuleException(
                'You are already waiting in the Truth or Dare queue.',
                ApiErrorCode::GameAlreadyInQueue,
            );
        }

        return DB::transaction(function () use ($user, $mode): TruthOrDareMatchStatusResource {
            TruthOrDareQueueEntry::query()->create([
                'user_id' => $user->id,
                'mode' => $mode,
                'status' => TruthOrDareQueueStatus::Searching,
                'join_cost_coins' => 0,
                'joined_at' => now(),
            ]);

            $entry = TruthOrDareQueueEntry::query()
                ->where('user_id', $user->id)
                ->where('status', TruthOrDareQueueStatus::Searching)
                ->latest('id')
                ->first();

            if ($entry) {
                $this->queueEngine->enqueue($entry);
            }

            ProcessTruthOrDareQueueJob::dispatch();
            $this->publishStatus($user);

            return $this->buildStatus($user);
        });
    }

    public function leaveQueue(User $user): TruthOrDareMatchStatusResource
    {
        $entry = TruthOrDareQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', TruthOrDareQueueStatus::Searching)
            ->first();

        if ($entry) {
            $entry->update([
                'status' => TruthOrDareQueueStatus::Cancelled,
                'left_at' => now(),
            ]);
            $this->queueEngine->dequeue($user->id);
        }

        $this->publishStatus($user);

        return $this->buildStatus($user);
    }

    public function status(User $user): TruthOrDareMatchStatusResource
    {
        return $this->buildStatus($user);
    }

    public function refreshStatus(User $user): void
    {
        $this->publishStatus($user);
    }

    private function buildStatus(User $user): TruthOrDareMatchStatusResource
    {
        $searching = TruthOrDareQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', TruthOrDareQueueStatus::Searching)
            ->latest('id')
            ->first();

        if ($searching) {
            return new TruthOrDareMatchStatusResource([
                'state' => 'searching',
                'mode' => $searching->mode->value,
                'joined_at' => $searching->joined_at?->toIso8601String(),
            ]);
        }

        $matched = TruthOrDareQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', TruthOrDareQueueStatus::Matched)
            ->whereNotNull('matched_session_id')
            ->latest('id')
            ->first();

        if ($matched) {
            return new TruthOrDareMatchStatusResource([
                'state' => 'matched',
                'mode' => $matched->mode->value,
                'session_id' => $matched->matched_session_id,
                'partner_user_id' => $matched->matched_user_id,
            ]);
        }

        return new TruthOrDareMatchStatusResource(['state' => 'none']);
    }

    private function hasSearchingEntry(User $user): bool
    {
        return TruthOrDareQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', TruthOrDareQueueStatus::Searching)
            ->exists();
    }

    private function publishStatus(User $user): void
    {
        $this->realtime->truthOrDareMatchStatus($user, $this->buildStatus($user)->resolve());
    }
}
