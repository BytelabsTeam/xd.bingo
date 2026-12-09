<?php

namespace App\Services\Matching;

use App\Contracts\Safety\BlockCheckerInterface;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\MatchPreference;
use App\Enums\MemberEventType;
use App\Enums\MessageContentType;
use App\Enums\ProductSettingKey;
use App\Enums\RandomMatchQueueStatus;
use App\Enums\ReportStatus;
use App\Enums\VerificationStatus;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberMatchHistory;
use App\Models\RandomMatchQueueEntry;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Chat\ChatInboxService;
use App\Services\Features\FeatureGateService;
use App\Services\Integration\IntegrationEventDispatcher;
use App\Services\Messaging\ChatMessageDeliveryService;
use App\Services\Observability\NahsenasMetrics;
use App\Services\Realtime\MemberRealtimeBroadcaster;
use App\Services\Settings\ProductSettingsService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RandomMatcher
{
    public function __construct(
        private readonly IntegrationEventDispatcher $events,
        private readonly ChatMessageDeliveryService $messageDelivery,
        private readonly RedisRandomQueueEngine $queueEngine,
        private readonly ProductSettingsService $settings,
        private readonly BlockCheckerInterface $blocks,
        private readonly ChatInboxService $inbox,
        private readonly NahsenasMetrics $metrics,
        private readonly TagMatchService $tagMatch,
        private readonly MemberRealtimeBroadcaster $realtime,
        private readonly FeatureGateService $featureGate,
    ) {}

    public function process(): void
    {
        $entries = RandomMatchQueueEntry::query()
            ->with('user')
            ->where('status', RandomMatchQueueStatus::Searching)
            ->orderBy('joined_at')
            ->get();

        $matched = [];

        foreach ($entries as $entry) {
            if (isset($matched[$entry->user_id])) {
                continue;
            }

            $partnerEntry = $this->findBestPartner($entry, $entries, $matched);

            if ($partnerEntry === null) {
                continue;
            }

            if (! $this->featureGate->canFormRandomMatch($entry->user, $partnerEntry->user)) {
                continue;
            }

            $this->createMatch($entry, $partnerEntry);
            $matched[$entry->user_id] = true;
            $matched[$partnerEntry->user_id] = true;
        }
    }

    /**
     * @param  Collection<int, RandomMatchQueueEntry>  $entries
     * @param  array<int, bool>  $matched
     */
    private function findBestPartner(
        RandomMatchQueueEntry $seeker,
        Collection $entries,
        array $matched,
    ): ?RandomMatchQueueEntry {
        $candidates = $entries->filter(function (RandomMatchQueueEntry $candidate) use ($seeker, $matched): bool {
            if ($candidate->user_id === $seeker->user_id) {
                return false;
            }

            if (isset($matched[$candidate->user_id])) {
                return false;
            }

            return $this->areCompatible($seeker, $candidate);
        });

        if ($candidates->isEmpty()) {
            return null;
        }

        return $candidates
            ->sortByDesc(fn (RandomMatchQueueEntry $c) => $this->scorePair($seeker, $c))
            ->sortBy(fn (RandomMatchQueueEntry $c) => $c->joined_at)
            ->first();
    }

    private function areCompatible(RandomMatchQueueEntry $a, RandomMatchQueueEntry $b): bool
    {
        if (! $this->preferencesCompatible($a, $b->user) || ! $this->preferencesCompatible($b, $a->user)) {
            return false;
        }

        if (! $this->ageCompatible($a, $b->user) || ! $this->ageCompatible($b, $a->user)) {
            return false;
        }

        if ($a->filter_province_id && $b->user->province_id !== $a->filter_province_id) {
            return false;
        }

        if ($b->filter_province_id && $a->user->province_id !== $b->filter_province_id) {
            return false;
        }

        if ($a->filter_city_id && $b->user->city_id !== $a->filter_city_id) {
            return false;
        }

        if ($b->filter_city_id && $a->user->city_id !== $b->filter_city_id) {
            return false;
        }

        if (! $this->tagPreferencesCompatible($a, $b->user) || ! $this->tagPreferencesCompatible($b, $a->user)) {
            return false;
        }

        if ($this->recentlyMatched($a->user_id, $b->user_id)) {
            return false;
        }

        $userA = User::query()->find($a->user_id);
        $userB = User::query()->find($b->user_id);
        if ($userA && $userB) {
            try {
                $this->blocks->assertNotBlocked($userA, $userB);
            } catch (BusinessRuleException) {
                return false;
            }
        }

        if ($this->openReportCount($a->user_id) >= 3 || $this->openReportCount($b->user_id) >= 3) {
            return false;
        }

        return true;
    }

    private function openReportCount(int $userId): int
    {
        return UserReport::query()
            ->where('reported_user_id', $userId)
            ->where('status', ReportStatus::Open)
            ->count();
    }

    private function tagPreferencesCompatible(RandomMatchQueueEntry $entry, User $partner): bool
    {
        $desired = $entry->desired_tag_ids ?? [];

        return $this->tagMatch->partnerMatchesDesired($entry->user, $partner, $desired);
    }

    private function preferencesCompatible(RandomMatchQueueEntry $entry, User $partner): bool
    {
        if (! $entry->hasQueueFilters()) {
            return $this->oppositeGenderCompatible($entry->user, $partner);
        }

        $preference = $entry->match_preference ?? MatchPreference::Anyone;

        return match ($preference) {
            MatchPreference::Anyone => true,
            MatchPreference::MaleOnly => $partner->gender === Gender::Male,
            MatchPreference::FemaleOnly => $partner->gender === Gender::Female,
        };
    }

    private function oppositeGenderCompatible(User $seeker, User $partner): bool
    {
        if ($seeker->gender === null || $partner->gender === null) {
            return false;
        }

        return $seeker->gender !== $partner->gender;
    }

    private function ageCompatible(RandomMatchQueueEntry $entry, User $partner): bool
    {
        if ($entry->age_min === null && $entry->age_max === null) {
            return true;
        }

        $age = $partner->age();
        if ($age === null) {
            return false;
        }

        if ($entry->age_min !== null && $age < $entry->age_min) {
            return false;
        }

        if ($entry->age_max !== null && $age > $entry->age_max) {
            return false;
        }

        return true;
    }

    private function scorePair(RandomMatchQueueEntry $a, RandomMatchQueueEntry $b): int
    {
        $weights = $this->settings->getArray(ProductSettingKey::MatchQueueWeights, [
            'province' => 50,
            'city' => 30,
            'verified' => 5,
            'completeness' => 3,
        ]);

        $score = 0;

        $waitA = now()->diffInSeconds($a->joined_at);
        $waitB = now()->diffInSeconds($b->joined_at);
        $score += (int) min($waitA, $waitB);

        if (! $a->filter_province_id && $a->user->province_id && $a->user->province_id === $b->user->province_id) {
            $score += (int) ($weights['province'] ?? 50);
        }

        if (! $a->filter_city_id && $a->user->city_id && $a->user->city_id === $b->user->city_id) {
            $score += (int) ($weights['city'] ?? 30);
        }

        if ($a->user->verification_status === VerificationStatus::Verified) {
            $score += (int) ($weights['verified'] ?? 5);
        }

        if ($b->user->verification_status === VerificationStatus::Verified) {
            $score += (int) ($weights['verified'] ?? 5);
        }

        if ($this->openReportCount($b->user_id) > 0) {
            $score -= min(20, $this->openReportCount($b->user_id) * 5);
        }

        if ($a->user->display_name && $a->user->gender && $a->user->birth_date) {
            $score += (int) ($weights['completeness'] ?? 3);
        }

        return $score;
    }

    private function recentlyMatched(int $userA, int $userB): bool
    {
        $since = now()->subDays($this->settings->getInt(ProductSettingKey::MatchCooldownDays, 7));

        return MemberMatchHistory::query()
            ->where('matched_at', '>=', $since)
            ->where(function ($q) use ($userA, $userB): void {
                $q->where(fn ($q2) => $q2->where('user_a_id', $userA)->where('user_b_id', $userB))
                    ->orWhere(fn ($q2) => $q2->where('user_a_id', $userB)->where('user_b_id', $userA));
            })
            ->exists();
    }

    private function createMatch(RandomMatchQueueEntry $a, RandomMatchQueueEntry $b): void
    {
        $session = null;
        $systemMessage = null;

        DB::transaction(function () use ($a, $b, &$session, &$systemMessage): void {
            $session = ChatSession::query()->create([
                'product_line' => ChatProductLine::RandomMatch,
                'status' => ChatSessionStatus::Active,
                'member_one_id' => $a->user_id,
                'member_two_id' => $b->user_id,
                'started_at' => now(),
                'last_message_at' => now(),
            ]);

            $a->update(['status' => RandomMatchQueueStatus::Matched]);
            $b->update(['status' => RandomMatchQueueStatus::Matched]);

            $this->queueEngine->dequeue($a->user_id);
            $this->queueEngine->dequeue($b->user_id);

            MemberMatchHistory::query()->create([
                'user_a_id' => min($a->user_id, $b->user_id),
                'user_b_id' => max($a->user_id, $b->user_id),
                'matched_at' => now(),
            ]);

            $systemMessage = ChatMessage::query()->create([
                'session_id' => $session->id,
                'sender_id' => $a->user_id,
                'content_type' => MessageContentType::System,
                'body' => 'Match found',
                'system_event' => 'MatchFound',
                'created_at' => now(),
            ]);

            $userA = User::query()->find($a->user_id);
            $userB = User::query()->find($b->user_id);

            if ($userA) {
                $this->events->dispatchToAllLinkedPlatforms(MemberEventType::MatchFound, $userA, [
                    'session_id' => $session->id,
                    'partner_user_id' => $b->user_id,
                ]);
            }

            if ($userB) {
                $this->events->dispatchToAllLinkedPlatforms(MemberEventType::MatchFound, $userB, [
                    'session_id' => $session->id,
                    'partner_user_id' => $a->user_id,
                ]);
            }
        });

        if ($session && $systemMessage) {
            $this->messageDelivery->deliver($systemMessage->id);
            $this->inbox->upsertForSession($session->fresh(['memberOne', 'memberTwo']), $systemMessage);

            $userA = User::query()->find($a->user_id);
            $userB = User::query()->find($b->user_id);

            if ($userA) {
                app(RandomMatchService::class)->publishStatus($userA);
            }

            if ($userB) {
                app(RandomMatchService::class)->publishStatus($userB);
            }
        }

        if ($this->metrics->enabled()) {
            $hasFilters = $a->filter_province_id !== null
                || $a->filter_city_id !== null
                || $a->age_min !== null
                || $a->age_max !== null
                || $b->filter_province_id !== null
                || $b->filter_city_id !== null
                || $b->age_min !== null
                || $b->age_max !== null
                || $a->total_filter_cost_coins > 0
                || $b->total_filter_cost_coins > 0;

            $this->metrics->incrementRandomMatchCompleted($hasFilters);

            $waitA = now()->diffInSeconds($a->joined_at);
            $waitB = now()->diffInSeconds($b->joined_at);
            $this->metrics->observeRandomMatchWait((float) max($waitA, $waitB));
        }
    }
}
