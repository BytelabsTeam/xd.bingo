<?php

namespace App\Services\Matching;

use App\Contracts\Matching\RandomQueueEngineInterface;
use App\DTO\Matching\RandomMatchJoinData;
use App\Enums\ChatSessionStatus;
use App\Enums\MemberEventType;
use App\Enums\ProductSettingKey;
use App\Enums\ProductFeature;
use App\Enums\RandomMatchQueueStatus;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\RandomMatchJoinResultResource;
use App\Http\Resources\RandomMatchStatusResource;
use App\Jobs\ProcessRandomQueueJob;
use App\Models\ChatSession;
use App\Models\RandomMatchQueueEntry;
use App\Models\RandomMatchQueueFilter;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Profile\PrimaryFaceGate;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Services\Settings\ProductSettingsService;
use App\Support\ApiErrorCode;
use Illuminate\Support\Facades\DB;

class RandomMatchService
{
    public function __construct(
        private readonly RandomMatchPricingService $pricing,
        private readonly RandomQueueEngineInterface $queueEngine,
        private readonly ProductSettingsService $settings,
        private readonly IntegrationEventDispatcher $events,
        private readonly ChatInboxService $inbox,
        private readonly NahsenasMetrics $metrics,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly FeatureGateService $featureGate,
        private readonly RandomMatchStatusCache $statusCache,
        private readonly PrimaryFaceGate $primaryFaceGate,
    ) {}

    public function joinQueue(User $user, RandomMatchJoinData $data): RandomMatchJoinResultResource
    {
        $this->featureGate->assertFeature($user, ProductFeature::RandomMatch);

        if ($this->hasSearchingEntry($user)) {
            throw new BusinessRuleException(
                'You are already waiting in the random match queue.',
                ApiErrorCode::MatchingAlreadyInQueue,
            );
        }

        $this->assertQueueEligibility($user, $data);

        $filterQuote = $this->pricing->quoteForJoin($data);
        $quote = $this->combineJoinQuote(0, $filterQuote);

        return DB::transaction(function () use ($user, $data, $filterQuote, $quote): RandomMatchJoinResultResource {
            $entry = RandomMatchQueueEntry::query()->create([
                'user_id' => $user->id,
                'status' => RandomMatchQueueStatus::Searching,
                'match_preference' => $data->matchPreference,
                'age_min' => $data->ageMin,
                'age_max' => $data->ageMax,
                'filter_province_id' => $data->filterProvinceId,
                'filter_city_id' => $data->filterCityId,
                'desired_tag_ids' => $data->desiredTagIds,
                'total_filter_cost_coins' => 0,
                'base_join_cost_coins' => 0,
                'joined_at' => now(),
                'last_ping_at' => now(),
            ]);

            foreach ($filterQuote['lines'] as $line) {
                if ($line['filter_type_id'] === 0) {
                    continue;
                }

                RandomMatchQueueFilter::query()->create([
                    'queue_entry_id' => $entry->id,
                    'filter_type_id' => $line['filter_type_id'],
                    'filter_value' => $line['filter_value'],
                    'charged_coins' => 0,
                ]);
            }

            $this->queueEngine->enqueue($entry->fresh());

            ProcessRandomQueueJob::dispatch();

            if ($this->metrics->enabled()) {
                $this->metrics->incrementRandomMatchQueueJoin();
            }

            $this->publishStatus($user);

            return new RandomMatchJoinResultResource([
                'entry' => $entry->fresh(),
                'quote' => $quote,
            ]);
        });
    }

    public function leaveQueue(User $user): RandomMatchStatusResource
    {
        $entry = RandomMatchQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', RandomMatchQueueStatus::Searching)
            ->first();

        if ($entry) {
            $entry->update(['status' => RandomMatchQueueStatus::Left]);
            $this->queueEngine->dequeue($user->id);

            if ($this->metrics->enabled()) {
                $this->metrics->incrementRandomMatchQueueLeave();
            }
        }

        $this->forgetStatusCache((int) $user->id);
        $status = $this->status($user);
        if ($status instanceof RandomMatchStatusResource) {
            $this->realtime->randomMatchStatus($user, $status);
        }

        return $status instanceof RandomMatchStatusResource
            ? $status
            : new RandomMatchStatusResource([
                'queue' => null,
                'session' => null,
                'user' => $user,
            ]);
    }

    public function publishStatus(User $user): void
    {
        $this->forgetStatusCache((int) $user->id);
        $status = $this->status($user);
        if ($status instanceof RandomMatchStatusResource) {
            $this->realtime->randomMatchStatus($user, $status);
        }
    }

    public function status(User $user): RandomMatchStatusResource|array
    {
        $cached = $this->statusCache->get((int) $user->id);
        if ($cached !== null) {
            return $cached;
        }

        $entry = RandomMatchQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', RandomMatchQueueStatus::Searching)
            ->first();

        $session = ChatSession::query()
            ->where('status', ChatSessionStatus::Active)
            ->where(fn ($q) => $q->where('member_one_id', $user->id)->orWhere('member_two_id', $user->id))
            ->with(['memberOne', 'memberTwo'])
            ->first();

        $resource = new RandomMatchStatusResource([
            'queue' => $entry,
            'session' => $session,
            'user' => $user,
        ]);

        $payload = $resource->resolve();
        $this->statusCache->put((int) $user->id, $payload);

        return $resource;
    }

    public function forgetStatusCache(int $userId): void
    {
        $this->statusCache->forget($userId);
    }

    public function revealPartnerProfile(User $user, ChatSession $session): RandomMatchStatusResource
    {
        if (! $session->includesUser($user) || $session->status !== ChatSessionStatus::Active) {
            throw new BusinessRuleException(
                'This conversation is not available for profile reveal.',
                ApiErrorCode::MatchingInvalidRevealSession,
            );
        }

        DB::transaction(function () use ($user, $session): void {
            if ($session->member_one_id === $user->id) {
                $session->member_two_revealed = true;
            } else {
                $session->member_one_revealed = true;
            }

            $session->save();
        });

        $partner = $session->partnerOf($user);
        if ($partner) {
            $this->events->dispatchToAllLinkedPlatforms(MemberEventType::ProfileRevealed, $partner, [
                'session_id' => $session->id,
                'by_user_id' => $user->id,
            ]);
        }

        $this->inbox->refreshVisibilityForSession($session->fresh(['memberOne', 'memberTwo']));

        if ($this->metrics->enabled()) {
            $this->metrics->incrementRandomMatchReveal();
        }

        return $this->status($user->fresh());
    }

    private function assertQueueEligibility(User $user, RandomMatchJoinData $data): void
    {
        $rules = $this->settings->getArray(ProductSettingKey::MatchQueueEligibility, []);

        if (($rules['require_display_name'] ?? false) && ! $user->display_name) {
            throw new BusinessRuleException(
                'Please add a display name before joining the queue.',
                ApiErrorCode::MatchingDisplayNameRequired,
            );
        }

        if (($rules['require_gender'] ?? false) && ! $user->gender) {
            throw new BusinessRuleException(
                'Please set your gender before joining the queue.',
                ApiErrorCode::MatchingGenderRequired,
            );
        }

        if (($rules['require_birth_date'] ?? false) && ! $user->birth_date) {
            throw new BusinessRuleException(
                'Please add your birth date before joining the queue.',
                ApiErrorCode::MatchingBirthDateRequired,
            );
        }

        if (! $user->onboarding_completed) {
            throw new BusinessRuleException(
                'Please complete your profile setup before joining random match.',
                ApiErrorCode::MatchingOnboardingRequired,
            );
        }

        $this->primaryFaceGate->assertReady($user);

        if (! $data->hasQueueFilters() && ! $user->gender) {
            throw new BusinessRuleException(
                'Please set your gender or choose match filters before joining the queue.',
                ApiErrorCode::MatchingGenderRequiredNoFilters,
            );
        }
    }

    /**
     * @return array{total: int, lines: list<array<string, mixed>>}
     */
    public function quoteForJoin(RandomMatchJoinData $data): array
    {
        return $this->pricing->quoteForJoin($data);
    }

    /**
     * @param  array{total: int, lines: list<array<string, mixed>>}  $filterQuote
     * @return array{total: int, lines: list<array<string, mixed>>}
     */
    private function combineJoinQuote(int $baseCoins, array $filterQuote): array
    {
        $lines = $filterQuote['lines'];

        if ($baseCoins > 0) {
            array_unshift($lines, [
                'filter' => 'queue_join',
                'label' => 'Queue join',
                'coins' => $baseCoins,
                'filter_type_id' => 0,
                'filter_value' => [],
            ]);
        }

        return [
            'total' => $baseCoins + $filterQuote['total'],
            'lines' => $lines,
        ];
    }

    private function hasSearchingEntry(User $user): bool
    {
        return RandomMatchQueueEntry::query()
            ->where('user_id', $user->id)
            ->where('status', RandomMatchQueueStatus::Searching)
            ->exists();
    }
}
