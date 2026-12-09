<?php

namespace App\Services\Admin;

use App\Enums\BlockScope;
use App\Enums\ChatGameSessionStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\GameType;
use App\Enums\MessageContentType;
use App\Enums\PaymentStatus;
use App\Enums\ReportStatus;
use App\Enums\SubscriptionSource;
use App\Models\AiMatchListEntry;
use App\Models\ChatGameSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\MemberMatchHistory;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Models\PlanQuotaUsage;
use App\Models\QuizBattleQueueEntry;
use App\Models\RandomMatchQueueEntry;
use App\Models\TagPairMatchRun;
use App\Models\TruthOrDareQueueEntry;
use App\Models\User;
use App\Models\UserActivityEvent;
use App\Models\UserReport;
use App\Services\Analytics\UserActivityEventRecorder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminMemberUserAnalyticsService
{
    private const CACHE_TTL_SECONDS = 60;

    private const ANALYTICS_TIMEZONE = UserActivityEventRecorder::TIMEZONE;

    private const TEHRAN_OFFSET_MINUTES = 210;

    private const RANGES = ['7d', '30d', '90d', 'all'];

    /** Features whose usage is not fully tracked in domain tables. */
    private const PAID_ONLY_FEATURES = [
        'chat_ai_suggest',
    ];

    public function analytics(User $member, string $range = '30d'): array
    {
        if (! in_array($range, self::RANGES, true)) {
            $range = '30d';
        }

        return Cache::remember(
            $this->cacheKey($member->id, $range),
            self::CACHE_TTL_SECONDS,
            fn () => $this->build($member, $range),
        );
    }

    public function invalidateCache(int $memberId): void
    {
        foreach (self::RANGES as $range) {
            Cache::forget($this->cacheKey($memberId, $range));
        }
    }

    private function cacheKey(int $memberId, string $range): string
    {
        return "admin:member_user_analytics:{$memberId}:{$range}";
    }

    /** @return array<string, mixed> */
    private function build(User $member, string $range): array
    {
        $now = now();
        $since = $this->rangeSince($range, $now);
        $windowDays = $this->windowDays($range, $member, $now, $since);

        $features = $this->buildFeatures($member, $since);
        $health = $this->buildHealth($member, $features, $since, $windowDays, $now);
        $persona = $this->derivePersona($member, $health, $features);

        return [
            'range' => $range,
            'timezone' => self::ANALYTICS_TIMEZONE,
            'persona' => $persona,
            'health' => $health,
            'features' => $features,
            'activity' => $this->buildActivity($member, $since, $range),
            'social_funnel' => $this->buildSocialFunnel($member, $since),
            'time_to_value' => $this->buildTimeToValue($member),
            'chat_behavior' => $this->buildChatBehavior($member, $since),
            'economy_behavior' => $this->buildEconomyBehavior($member, $since, $features),
            'trust' => $this->buildTrust($member),
            'chat_requests' => $this->buildChatRequests($member, $since),
            'engagement_tier' => $this->buildEngagementTier($member),
        ];
    }

    private function rangeSince(string $range, Carbon $now): ?Carbon
    {
        return match ($range) {
            '7d' => $now->copy()->subDays(7),
            '30d' => $now->copy()->subDays(30),
            '90d' => $now->copy()->subDays(90),
            default => null,
        };
    }

    private function windowDays(string $range, User $member, Carbon $now, ?Carbon $since): int
    {
        if ($since !== null) {
            return max(1, (int) $since->diffInDays($now));
        }

        if ($member->created_at === null) {
            return 1;
        }

        return max(1, (int) $member->created_at->diffInDays($now));
    }

    /**
     * @param  list<array<string, mixed>>  $features
     * @return array<string, mixed>
     */
    private function buildHealth(User $member, array $features, ?Carbon $since, int $windowDays, Carbon $now): array
    {
        $lastActiveAt = $member->last_active_at;
        $daysSinceLastActive = $lastActiveAt !== null ? (int) $lastActiveAt->diffInDays($now) : null;

        $activeDaysQuery = UserActivityEvent::query()->where('user_id', $member->id);
        if ($since !== null) {
            $activeDaysQuery->where('activity_hour', '>=', $since);
        }
        $activeDays = $activeDaysQuery
            ->pluck('activity_hour')
            ->map(fn ($at) => Carbon::parse($at)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->toDateString())
            ->unique()
            ->count();

        $stickiness = $windowDays > 0
            ? round(($activeDays / $windowDays) * 100, 1)
            : 0.0;

        $usedFeatures = collect($features)->filter(fn (array $f) => ($f['lifetime_count'] ?? 0) > 0);
        $featureBreadth = $usedFeatures->count();
        $totalFeatures = count($features);

        $primary = collect($features)
            ->sortByDesc(fn (array $f) => (int) ($f['window_count'] ?? 0))
            ->first();

        $hasFirstMatch = MemberMatchHistory::query()
            ->where(fn ($q) => $q->where('user_a_id', $member->id)->orWhere('user_b_id', $member->id))
            ->exists();
        $hasFirstMessage = ChatMessage::withTrashed()
            ->where('sender_id', $member->id)
            ->where('content_type', '!=', MessageContentType::System)
            ->exists();
        $hasFirstPayment = Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid)
            ->exists();

        $isPayer = $hasFirstPayment;

        $lifetimePurchased = (int) Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid)
            ->sum('amount_irr');
        $lifetimeQuotaUsed = (int) PlanQuotaUsage::query()
            ->where('user_id', $member->id)
            ->sum('used');

        $openReports = UserReport::query()
            ->where('reported_user_id', $member->id)
            ->where('status', ReportStatus::Open)
            ->count();
        $blocksReceived = MemberBlock::query()
            ->where('blocked_user_id', $member->id)
            ->where('scope', BlockScope::Global)
            ->count();

        return [
            'days_since_signup' => $member->created_at ? (int) $member->created_at->diffInDays($now) : null,
            'days_since_last_active' => $daysSinceLastActive,
            'last_active_at' => $lastActiveAt?->toIso8601String(),
            'is_active_7d' => $lastActiveAt !== null && $lastActiveAt->gte($now->copy()->subDays(7)),
            'is_active_30d' => $lastActiveAt !== null && $lastActiveAt->gte($now->copy()->subDays(30)),
            'active_days' => $activeDays,
            'window_days' => $windowDays,
            'stickiness' => $stickiness,
            'activation' => [
                'onboarding_completed' => (bool) $member->onboarding_completed,
                'first_match' => $hasFirstMatch,
                'first_message' => $hasFirstMessage,
                'first_spend' => $hasFirstPayment,
            ],
            'feature_breadth' => $featureBreadth,
            'feature_breadth_total' => $totalFeatures,
            'primary_feature' => ($primary !== null && ($primary['window_count'] ?? 0) > 0)
                ? $primary['key']
                : null,
            'is_payer' => $isPayer,
            'lifetime_purchased' => $lifetimePurchased,
            'lifetime_spent' => $lifetimeQuotaUsed,
            'wallet_balance' => 0,
            'risk' => [
                'open_reports' => $openReports,
                'blocks_received' => $blocksReceived,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $health
     * @param  list<array<string, mixed>>  $features
     */
    private function derivePersona(User $member, array $health, array $features): string
    {
        if (! empty($health['risk']['open_reports']) || ($health['risk']['blocks_received'] ?? 0) >= 3) {
            return 'AtRisk';
        }

        if (! $member->onboarding_completed) {
            return 'Onboarding';
        }

        if (($health['days_since_last_active'] ?? 0) > 30) {
            return 'AtRisk';
        }

        if (! empty($health['is_payer']) && ($health['lifetime_purchased'] ?? 0) > 0) {
            return 'Payer';
        }

        $primary = $health['primary_feature'] ?? null;
        if (in_array($primary, ['truth_or_dare', 'quiz_battle', 'games'], true)) {
            return 'Gamer';
        }
        if (in_array($primary, ['random_match', 'ai_match', 'tag_pair_match', 'discovery'], true)) {
            return 'Matcher';
        }
        if (in_array($primary, ['direct_chat', 'direct_request', 'anonymous_link', 'likes'], true)) {
            $likesFeature = collect($features)->firstWhere('key', 'likes');
            $chatFeature = collect($features)->firstWhere('key', 'direct_chat');
            if (($likesFeature['window_count'] ?? 0) > ($chatFeature['window_count'] ?? 0) * 2) {
                return 'Lurker';
            }

            return 'Chatter';
        }

        if (($health['stickiness'] ?? 0) < 5 && ($health['feature_breadth'] ?? 0) <= 1) {
            return 'Lurker';
        }

        return $primary !== null ? 'Chatter' : 'Lurker';
    }

    /** @return list<array<string, mixed>> */
    private function buildFeatures(User $member, ?Carbon $since): array
    {
        $builders = [
            'random_match' => fn () => $this->featureRandomMatch($member, $since),
            'discovery' => fn () => $this->featureDiscovery($member, $since),
            'direct_chat' => fn () => $this->featureProductLine($member, ChatProductLine::DirectChat, $since),
            'direct_request' => fn () => $this->featureDirectRequest($member, $since),
            'ai_match' => fn () => $this->featureAiMatch($member, $since),
            'tag_pair_match' => fn () => $this->featureTagPair($member, $since),
            'likes' => fn () => $this->featureLikes($member, $since),
            'anonymous_link' => fn () => $this->featureProductLine($member, ChatProductLine::AnonymousLink, $since),
            'chat_ai_suggest' => fn () => $this->featureChatAiSuggest($member, $since),
            'truth_or_dare' => fn () => $this->featureTruthOrDare($member, $since),
            'quiz_battle' => fn () => $this->featureQuizBattle($member, $since),
            'support' => fn () => $this->featureProductLine($member, ChatProductLine::Support, $since),
        ];

        $rows = [];
        foreach ($builders as $key => $builder) {
            $row = $builder();
            $windowCount = (int) ($row['window_count'] ?? 0);
            $lifetimeCount = (int) ($row['lifetime_count'] ?? 0);

            $firstUsedAt = $row['first_used_at'] ?? null;
            $lastUsedAt = $row['last_used_at'] ?? null;
            $status = $this->featureStatus($lifetimeCount, $windowCount, $lastUsedAt);

            $rows[] = [
                'key' => $key,
                'status' => $status,
                'window_count' => $windowCount,
                'lifetime_count' => $lifetimeCount,
                'first_used_at' => $firstUsedAt,
                'last_used_at' => $lastUsedAt,
                'success' => $row['success'] ?? [],
                'paid_only_signal' => in_array($key, self::PAID_ONLY_FEATURES, true),
            ];
        }

        $maxWindow = max(1, collect($rows)->max('window_count') ?: 1);
        foreach ($rows as &$row) {
            $row['intensity'] = round(($row['window_count'] / $maxWindow) * 100, 1);
        }
        unset($row);

        return $rows;
    }

    private function featureStatus(int $lifetimeCount, int $windowCount, ?string $lastUsedAt): string
    {
        if ($lifetimeCount <= 0) {
            return 'never';
        }

        $recent = false;
        if ($lastUsedAt !== null) {
            try {
                $recent = Carbon::parse($lastUsedAt)->gte(now()->subDays(7));
            } catch (\Throwable) {
                $recent = false;
            }
        }

        if ($windowCount >= 10 || ($recent && $windowCount >= 4)) {
            return 'power';
        }
        if ($lifetimeCount >= 3 || $recent) {
            return 'adopted';
        }
        if ($lifetimeCount >= 1) {
            return 'tried';
        }

        return 'never';
    }

    /** @return array<string, mixed> */
    private function featureRandomMatch(User $member, ?Carbon $since): array
    {
        $queueQ = RandomMatchQueueEntry::query()->where('user_id', $member->id);
        $lifetimeJoins = (clone $queueQ)->count();
        $windowJoins = $since
            ? (clone $queueQ)->where('joined_at', '>=', $since)->count()
            : $lifetimeJoins;

        $sessions = $this->sessionsForProductLine($member, ChatProductLine::RandomMatch, null);
        $windowSessions = $since
            ? $this->sessionsForProductLine($member, ChatProductLine::RandomMatch, $since)
            : $sessions;

        $matchesQ = MemberMatchHistory::query()
            ->where(fn ($q) => $q->where('user_a_id', $member->id)->orWhere('user_b_id', $member->id));
        $lifetimeMatches = (clone $matchesQ)->count();
        $windowMatches = $since
            ? (clone $matchesQ)->where('matched_at', '>=', $since)->count()
            : $lifetimeMatches;

        $revealsQ = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('product_line', ChatProductLine::RandomMatch)
            ->where('partner_visibility', 'Revealed');
        $lifetimeReveals = (clone $revealsQ)->count();
        $windowReveals = $since
            ? (clone $revealsQ)->where('created_at', '>=', $since)->count()
            : $lifetimeReveals;

        $first = RandomMatchQueueEntry::query()
            ->where('user_id', $member->id)
            ->orderBy('joined_at')
            ->value('joined_at');
        $last = RandomMatchQueueEntry::query()
            ->where('user_id', $member->id)
            ->orderByDesc('joined_at')
            ->value('joined_at');

        $sessionMsgs = $this->messagesInProductLineSessions($member, ChatProductLine::RandomMatch, $since);

        return [
            'window_count' => max($windowJoins, $windowSessions),
            'lifetime_count' => max($lifetimeJoins, $sessions),
            'first_used_at' => $first?->toIso8601String(),
            'last_used_at' => $last?->toIso8601String(),
            'success' => [
                'queue_joins' => $windowJoins,
                'sessions' => $windowSessions,
                'matches' => $windowMatches,
                'reveals' => $windowReveals,
                'messages' => $sessionMsgs,
                'lifetime_matches' => $lifetimeMatches,
                'reveal_rate' => $windowSessions > 0
                    ? round(($windowReveals / $windowSessions) * 100, 1)
                    : null,
                'queue_efficiency' => $windowJoins > 0
                    ? round(($windowMatches / $windowJoins) * 100, 1)
                    : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureDiscovery(User $member, ?Carbon $since): array
    {
        $boostActive = $member->boost_expires_at !== null && $member->boost_expires_at->isFuture();

        return [
            'window_count' => $boostActive ? 1 : 0,
            'lifetime_count' => $member->boost_expires_at !== null ? 1 : 0,
            'first_used_at' => null,
            'last_used_at' => $member->boost_expires_at?->toIso8601String(),
            'success' => [
                'boost_active' => $boostActive,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureProductLine(User $member, ChatProductLine $line, ?Carbon $since): array
    {
        $lifetime = $this->sessionsForProductLine($member, $line, null);
        $window = $since ? $this->sessionsForProductLine($member, $line, $since) : $lifetime;
        $msgs = $this->messagesInProductLineSessions($member, $line, $since);

        $bounds = $this->sessionBounds($member, $line);

        return [
            'window_count' => $window,
            'lifetime_count' => $lifetime,
            'first_used_at' => $bounds['first'],
            'last_used_at' => $bounds['last'],
            'success' => [
                'sessions' => $window,
                'messages' => $msgs,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureDirectRequest(User $member, ?Carbon $since): array
    {
        $base = ChatSession::query()->where('product_line', ChatProductLine::DirectRequest);

        $outgoing = (clone $base)->where('initiator_id', $member->id);
        $incoming = (clone $base)->where('recipient_id', $member->id);

        $lifetimeOut = (clone $outgoing)->count();
        $lifetimeIn = (clone $incoming)->count();
        $windowOut = $since ? (clone $outgoing)->where('created_at', '>=', $since)->count() : $lifetimeOut;
        $windowIn = $since ? (clone $incoming)->where('created_at', '>=', $since)->count() : $lifetimeIn;

        $acceptedOut = (clone $outgoing)->where('request_status', ChatRequestStatus::Accepted);
        $windowAcceptedOut = $since
            ? (clone $acceptedOut)->where('created_at', '>=', $since)->count()
            : (clone $acceptedOut)->count();

        $acceptRate = $windowOut > 0 ? round(($windowAcceptedOut / $windowOut) * 100, 1) : null;

        $first = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectRequest)
            ->where(fn ($q) => $q->where('initiator_id', $member->id)->orWhere('recipient_id', $member->id))
            ->orderBy('created_at')
            ->value('created_at');
        $last = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectRequest)
            ->where(fn ($q) => $q->where('initiator_id', $member->id)->orWhere('recipient_id', $member->id))
            ->orderByDesc('created_at')
            ->value('created_at');

        return [
            'window_count' => $windowOut + $windowIn,
            'lifetime_count' => $lifetimeOut + $lifetimeIn,
            'first_used_at' => $first?->toIso8601String(),
            'last_used_at' => $last?->toIso8601String(),
            'success' => [
                'outgoing' => $windowOut,
                'incoming' => $windowIn,
                'accepted_outgoing' => $windowAcceptedOut,
                'accept_rate' => $acceptRate,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureAiMatch(User $member, ?Carbon $since): array
    {
        $entries = AiMatchListEntry::query()->where('viewer_id', $member->id);
        $lifetimeEntries = (clone $entries)->count();
        $windowEntries = $since
            ? (clone $entries)->where('period_date', '>=', $since->toDateString())->count()
            : $lifetimeEntries;

        $lifetimeDays = (int) (clone $entries)->distinct('period_date')->count('period_date');
        $windowDays = $since
            ? (int) (clone $entries)->where('period_date', '>=', $since->toDateString())->distinct('period_date')->count('period_date')
            : $lifetimeDays;

        $unlocks = AiMatchListEntry::query()
            ->where('viewer_id', $member->id)
            ->where(fn ($q) => $q->whereNotNull('unlocked_at')->orWhere('photo_visible', true));
        $lifetimeUnlocks = (clone $unlocks)->count();
        $windowUnlocks = $since
            ? (clone $unlocks)->where(function ($q) use ($since): void {
                $q->where('unlocked_at', '>=', $since)
                    ->orWhere(fn ($q2) => $q2->where('photo_visible', true)->where('period_date', '>=', $since->toDateString()));
            })->count()
            : $lifetimeUnlocks;

        $first = AiMatchListEntry::query()->where('viewer_id', $member->id)->orderBy('period_date')->value('period_date');
        $last = AiMatchListEntry::query()->where('viewer_id', $member->id)->orderByDesc('period_date')->value('period_date');

        return [
            'window_count' => max($windowDays, $windowUnlocks),
            'lifetime_count' => max($lifetimeDays, $lifetimeUnlocks),
            'first_used_at' => $first ? Carbon::parse($first)->startOfDay()->toIso8601String() : null,
            'last_used_at' => $last ? Carbon::parse($last)->endOfDay()->toIso8601String() : null,
            'success' => [
                'list_days' => $windowDays,
                'list_entries' => $windowEntries,
                'unlocks' => $windowUnlocks,
                'unlock_rate' => $windowEntries > 0
                    ? round(($windowUnlocks / $windowEntries) * 100, 1)
                    : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureTagPair(User $member, ?Carbon $since): array
    {
        $runs = TagPairMatchRun::query()->where('seeker_id', $member->id);
        $lifetime = (clone $runs)->count();
        $window = $since ? (clone $runs)->where('created_at', '>=', $since)->count() : $lifetime;
        $avgScore = $since
            ? (clone $runs)->where('created_at', '>=', $since)->avg('score')
            : (clone $runs)->avg('score');

        $first = (clone $runs)->orderBy('created_at')->value('created_at');
        $last = TagPairMatchRun::query()->where('seeker_id', $member->id)->orderByDesc('created_at')->value('created_at');

        return [
            'window_count' => $window,
            'lifetime_count' => $lifetime,
            'first_used_at' => $first?->toIso8601String(),
            'last_used_at' => $last?->toIso8601String(),
            'success' => [
                'runs' => $window,
                'avg_score' => $avgScore !== null ? round((float) $avgScore, 1) : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureChatAiSuggest(User $member, ?Carbon $since): array
    {
        unset($member, $since);

        return [
            'window_count' => 0,
            'lifetime_count' => 0,
            'first_used_at' => null,
            'last_used_at' => null,
            'success' => [],
        ];
    }

    /** @return array<string, mixed> */
    private function featureLikes(User $member, ?Carbon $since): array
    {
        $sent = MemberLike::query()->where('liker_id', $member->id);
        $received = MemberLike::query()->where('liked_id', $member->id);

        $lifetimeSent = (clone $sent)->count();
        $windowSent = $since ? (clone $sent)->where('created_at', '>=', $since)->count() : $lifetimeSent;
        $lifetimeReceived = (clone $received)->count();
        $windowReceived = $since ? (clone $received)->where('created_at', '>=', $since)->count() : $lifetimeReceived;

        $matched = MemberLike::query()
            ->where('liker_id', $member->id)
            ->whereNotNull('matched_at');
        $windowMatched = $since
            ? (clone $matched)->where('matched_at', '>=', $since)->count()
            : (clone $matched)->count();

        $unlocked = MemberLike::query()
            ->where(fn ($q) => $q->where('liker_id', $member->id)->orWhere('liked_id', $member->id))
            ->whereNotNull('unlocked_at');
        $windowUnlocked = $since
            ? (clone $unlocked)->where('unlocked_at', '>=', $since)->count()
            : (clone $unlocked)->count();

        $withChat = MemberLike::query()
            ->where('liker_id', $member->id)
            ->whereNotNull('chat_session_id');
        $windowWithChat = $since
            ? (clone $withChat)->where('matched_at', '>=', $since)->count()
            : (clone $withChat)->count();

        $first = MemberLike::query()
            ->where(fn ($q) => $q->where('liker_id', $member->id)->orWhere('liked_id', $member->id))
            ->orderBy('created_at')
            ->value('created_at');
        $last = MemberLike::query()
            ->where(fn ($q) => $q->where('liker_id', $member->id)->orWhere('liked_id', $member->id))
            ->orderByDesc('created_at')
            ->value('created_at');

        return [
            'window_count' => $windowSent + $windowReceived,
            'lifetime_count' => $lifetimeSent + $lifetimeReceived,
            'first_used_at' => $first?->toIso8601String(),
            'last_used_at' => $last?->toIso8601String(),
            'success' => [
                'sent' => $windowSent,
                'received' => $windowReceived,
                'matched' => $windowMatched,
                'unlocked' => $windowUnlocked,
                'chats_from_likes' => $windowWithChat,
                'match_rate' => $windowSent > 0
                    ? round(($windowMatched / $windowSent) * 100, 1)
                    : null,
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureTruthOrDare(User $member, ?Carbon $since): array
    {
        $queue = TruthOrDareQueueEntry::query()->where('user_id', $member->id);
        $lifetimeQueue = (clone $queue)->count();
        $windowQueue = $since ? (clone $queue)->where('joined_at', '>=', $since)->count() : $lifetimeQueue;

        $games = ChatGameSession::query()
            ->where('game_type', GameType::TruthOrDare)
            ->where(function ($q) use ($member): void {
                $q->where('started_by_id', $member->id)
                    ->orWhereHas('chatSession', function ($cs) use ($member): void {
                        $cs->where('member_one_id', $member->id)
                            ->orWhere('member_two_id', $member->id);
                    });
            });

        $lifetimeGames = (clone $games)->count();
        $windowGames = $since ? (clone $games)->where('started_at', '>=', $since)->count() : $lifetimeGames;
        $completed = (clone $games)->where('status', ChatGameSessionStatus::Ended);
        $windowCompleted = $since
            ? (clone $completed)->where('started_at', '>=', $since)->count()
            : (clone $completed)->count();

        $firstQ = TruthOrDareQueueEntry::query()->where('user_id', $member->id)->orderBy('joined_at')->value('joined_at');
        $firstG = ChatGameSession::query()
            ->where('game_type', GameType::TruthOrDare)
            ->where('started_by_id', $member->id)
            ->orderBy('started_at')
            ->value('started_at');
        $lastQ = TruthOrDareQueueEntry::query()->where('user_id', $member->id)->orderByDesc('joined_at')->value('joined_at');
        $lastG = ChatGameSession::query()
            ->where('game_type', GameType::TruthOrDare)
            ->where('started_by_id', $member->id)
            ->orderByDesc('started_at')
            ->value('started_at');

        $first = collect([$firstQ, $firstG])->filter()->sort()->first();
        $last = collect([$lastQ, $lastG])->filter()->sortDesc()->first();

        return [
            'window_count' => max($windowQueue, $windowGames),
            'lifetime_count' => max($lifetimeQueue, $lifetimeGames),
            'first_used_at' => $first?->toIso8601String(),
            'last_used_at' => $last?->toIso8601String(),
            'success' => [
                'queue_joins' => $windowQueue,
                'games' => $windowGames,
                'completed' => $windowCompleted,
                'abandoned' => max(0, $windowGames - $windowCompleted),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function featureQuizBattle(User $member, ?Carbon $since): array
    {
        $queue = QuizBattleQueueEntry::query()->where('user_id', $member->id);
        $lifetimeQueue = (clone $queue)->count();
        $windowQueue = $since ? (clone $queue)->where('joined_at', '>=', $since)->count() : $lifetimeQueue;

        $games = ChatGameSession::query()
            ->where('game_type', GameType::QuizBattle)
            ->where(function ($q) use ($member): void {
                $q->where('started_by_id', $member->id)
                    ->orWhereHas('chatSession', function ($cs) use ($member): void {
                        $cs->where('member_one_id', $member->id)
                            ->orWhere('member_two_id', $member->id);
                    });
            });

        $lifetimeGames = (clone $games)->count();
        $windowGames = $since ? (clone $games)->where('started_at', '>=', $since)->count() : $lifetimeGames;
        $completed = (clone $games)->where('status', ChatGameSessionStatus::Ended);
        $windowCompleted = $since
            ? (clone $completed)->where('started_at', '>=', $since)->count()
            : (clone $completed)->count();

        $firstQ = QuizBattleQueueEntry::query()->where('user_id', $member->id)->orderBy('joined_at')->value('joined_at');
        $firstG = ChatGameSession::query()
            ->where('game_type', GameType::QuizBattle)
            ->where('started_by_id', $member->id)
            ->orderBy('started_at')
            ->value('started_at');
        $lastQ = QuizBattleQueueEntry::query()->where('user_id', $member->id)->orderByDesc('joined_at')->value('joined_at');
        $lastG = ChatGameSession::query()
            ->where('game_type', GameType::QuizBattle)
            ->where('started_by_id', $member->id)
            ->orderByDesc('started_at')
            ->value('started_at');

        $first = collect([$firstQ, $firstG])->filter()->sort()->first();
        $last = collect([$lastQ, $lastG])->filter()->sortDesc()->first();

        return [
            'window_count' => max($windowQueue, $windowGames),
            'lifetime_count' => max($lifetimeQueue, $lifetimeGames),
            'first_used_at' => $first?->toIso8601String(),
            'last_used_at' => $last?->toIso8601String(),
            'success' => [
                'queue_joins' => $windowQueue,
                'games' => $windowGames,
                'completed' => $windowCompleted,
                'abandoned' => max(0, $windowGames - $windowCompleted),
            ],
        ];
    }

    private function sessionsForProductLine(User $member, ChatProductLine $line, ?Carbon $since): int
    {
        $q = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('product_line', $line);

        if ($since !== null) {
            $q->where(function ($inner) use ($since): void {
                $inner->where('last_message_at', '>=', $since)
                    ->orWhere('created_at', '>=', $since);
            });
        }

        return $q->count();
    }

    /** @return array{first: ?string, last: ?string} */
    private function sessionBounds(User $member, ChatProductLine $line): array
    {
        $first = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('product_line', $line)
            ->orderBy('created_at')
            ->value('created_at');
        $last = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('product_line', $line)
            ->orderByDesc(DB::raw('COALESCE(last_message_at, created_at)'))
            ->first();

        $lastAt = $last?->last_message_at ?? $last?->created_at;

        return [
            'first' => $first?->toIso8601String(),
            'last' => $lastAt?->toIso8601String(),
        ];
    }

    private function messagesInProductLineSessions(User $member, ChatProductLine $line, ?Carbon $since): int
    {
        $sessionIds = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('product_line', $line)
            ->pluck('session_id');

        if ($sessionIds->isEmpty()) {
            return 0;
        }

        $q = ChatMessage::withTrashed()
            ->whereIn('session_id', $sessionIds)
            ->where('sender_id', $member->id)
            ->where('content_type', '!=', MessageContentType::System);

        if ($since !== null) {
            $q->where('created_at', '>=', $since);
        }

        return $q->count();
    }

    /** @return array<string, mixed> */
    private function buildActivity(User $member, ?Carbon $since, string $range): array
    {
        $trendSince = $since ?? ($member->created_at?->copy() ?? now()->subDays(90));
        if ($range === 'all' && $member->created_at !== null && $member->created_at->lt(now()->subDays(180))) {
            // Cap daily trend series for very old accounts.
            $trendSince = now()->subDays(180);
        }

        $presenceRows = UserActivityEvent::query()
            ->where('user_id', $member->id)
            ->where('activity_hour', '>=', $trendSince)
            ->get(['activity_hour']);

        $presenceByDay = [];
        $hourlyPresence = array_fill(0, 24, 0);
        $dowHour = [];
        for ($d = 0; $d < 7; $d++) {
            for ($h = 0; $h < 24; $h++) {
                $dowHour[] = ['dow' => $d, 'hour' => $h, 'engagers' => 0];
            }
        }
        $dowHourIndex = [];
        foreach ($dowHour as $i => $cell) {
            $dowHourIndex["{$cell['dow']}:{$cell['hour']}"] = $i;
        }

        foreach ($presenceRows as $row) {
            $local = Carbon::parse($row->activity_hour)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES);
            $day = $local->toDateString();
            $presenceByDay[$day] = ($presenceByDay[$day] ?? 0) + 1;
            $hour = (int) $local->format('G');
            $hourlyPresence[$hour]++;
            $dow = (int) $local->dayOfWeek; // 0=Sun
            $idx = $dowHourIndex["{$dow}:{$hour}"] ?? null;
            if ($idx !== null) {
                $dowHour[$idx]['engagers']++;
            }
        }

        $messagesByDay = [];
        ChatMessage::withTrashed()
            ->where('sender_id', $member->id)
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $trendSince)
            ->pluck('created_at')
            ->each(function ($ts) use (&$messagesByDay): void {
                $day = Carbon::parse($ts)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->toDateString();
                $messagesByDay[$day] = ($messagesByDay[$day] ?? 0) + 1;
            });

        $spendByDay = [];
        Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid)
            ->where('paid_at', '>=', $trendSince)
            ->get(['paid_at', 'amount_irr'])
            ->each(function ($row) use (&$spendByDay): void {
                $day = Carbon::parse($row->paid_at)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->toDateString();
                $spendByDay[$day] = ($spendByDay[$day] ?? 0) + (int) $row->amount_irr;
            });

        $days = collect($presenceByDay)->keys()
            ->merge(array_keys($messagesByDay))
            ->merge(array_keys($spendByDay))
            ->unique()
            ->sort()
            ->values();

        // Fill continuous range when bounded.
        if ($since !== null || $range !== 'all') {
            $cursor = $trendSince->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->startOfDay();
            $end = now()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->startOfDay();
            $filled = [];
            while ($cursor->lte($end)) {
                $filled[] = $cursor->toDateString();
                $cursor->addDay();
            }
            $days = collect($filled);
        }

        $dailyTrend = $days->map(fn (string $day) => [
            'date' => $day,
            'presence_hours' => (int) ($presenceByDay[$day] ?? 0),
            'messages_sent' => (int) ($messagesByDay[$day] ?? 0),
            'payments_irr' => (int) ($spendByDay[$day] ?? 0),
        ])->values()->all();

        $volumeHourly = $this->buildVolumeByHour($member, $since ?? $trendSince);

        return [
            'daily_trend' => $dailyTrend,
            'hourly_presence' => collect($hourlyPresence)->map(fn (int $v, int $h) => [
                'hour' => $h,
                'count' => $v,
            ])->values()->all(),
            'hourly_volume' => $volumeHourly,
            'dow_hour_heatmap' => $dowHour,
        ];
    }

    /** @return list<array<string, int>> */
    private function buildVolumeByHour(User $member, Carbon $since): array
    {
        $hours = [];
        for ($h = 0; $h < 24; $h++) {
            $hours[$h] = [
                'hour' => $h,
                'messages' => 0,
                'likes' => 0,
                'matches' => 0,
                'chat_starts' => 0,
            ];
        }

        $bump = function (Collection $timestamps, string $key) use (&$hours): void {
            foreach ($timestamps as $ts) {
                if ($ts === null) {
                    continue;
                }
                $local = Carbon::parse($ts)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES);
                $h = (int) $local->format('G');
                $hours[$h][$key]++;
            }
        };

        $bump(
            ChatMessage::withTrashed()
                ->where('sender_id', $member->id)
                ->where('content_type', '!=', MessageContentType::System)
                ->where('created_at', '>=', $since)
                ->pluck('created_at'),
            'messages',
        );
        $bump(
            MemberLike::query()
                ->where('liker_id', $member->id)
                ->where('created_at', '>=', $since)
                ->pluck('created_at'),
            'likes',
        );
        $bump(
            MemberMatchHistory::query()
                ->where(fn ($q) => $q->where('user_a_id', $member->id)->orWhere('user_b_id', $member->id))
                ->where('matched_at', '>=', $since)
                ->pluck('matched_at'),
            'matches',
        );
        $bump(
            MemberChatInbox::query()
                ->where('user_id', $member->id)
                ->where('created_at', '>=', $since)
                ->pluck('created_at'),
            'chat_starts',
        );

        return array_values($hours);
    }

    /** @return array<string, mixed> */
    private function buildSocialFunnel(User $member, ?Carbon $since): array
    {
        $likesQ = MemberLike::query()->where('liker_id', $member->id);
        if ($since !== null) {
            $likesQ->where('created_at', '>=', $since);
        }
        $likesSent = (clone $likesQ)->count();
        $matched = (clone $likesQ)->whereNotNull('matched_at')->count();
        $messaged = (clone $likesQ)->whereNotNull('chat_session_id')->count();

        $steps = [
            ['key' => 'likes_sent', 'count' => $likesSent],
            ['key' => 'matched', 'count' => $matched],
            ['key' => 'messaged', 'count' => $messaged],
        ];

        foreach ($steps as $i => &$step) {
            $prev = $i === 0 ? $likesSent : $steps[$i - 1]['count'];
            $step['percent_of_total'] = $likesSent > 0
                ? round(($step['count'] / $likesSent) * 100, 1)
                : 0.0;
            $step['percent_of_previous'] = $prev > 0
                ? round(($step['count'] / $prev) * 100, 1)
                : 0.0;
        }
        unset($step);

        return [
            'steps' => $steps,
            'like_to_match_rate' => $likesSent > 0 ? round(($matched / $likesSent) * 100, 1) : null,
            'match_to_message_rate' => $matched > 0 ? round(($messaged / $matched) * 100, 1) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function buildTimeToValue(User $member): array
    {
        $signup = $member->created_at;
        if ($signup === null) {
            return [
                'hours_to_onboarding_complete' => null,
                'hours_to_first_session' => null,
                'hours_to_first_match' => null,
                'hours_to_first_message' => null,
                'hours_to_first_inbound_reply' => null,
                'hours_to_first_spend' => null,
            ];
        }

        $hours = static function (?Carbon $at) use ($signup): ?float {
            if ($at === null) {
                return null;
            }

            return round($signup->diffInMinutes($at) / 60, 2);
        };

        $onboardingAt = $member->onboarding_completed
            ? MemberSubscription::query()
                ->where('user_id', $member->id)
                ->where('source', SubscriptionSource::Reward)
                ->get()
                ->filter(fn (MemberSubscription $row): bool => ($row->meta['reward_reason'] ?? null) === 'profile_completion')
                ->sortBy('created_at')
                ->first()?->created_at
            : null;

        $firstSession = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->orderBy('created_at')
            ->value('created_at');

        $firstMatch = MemberMatchHistory::query()
            ->where(fn ($q) => $q->where('user_a_id', $member->id)->orWhere('user_b_id', $member->id))
            ->orderBy('matched_at')
            ->value('matched_at');

        $firstMessage = ChatMessage::withTrashed()
            ->where('sender_id', $member->id)
            ->where('content_type', '!=', MessageContentType::System)
            ->orderBy('created_at')
            ->value('created_at');

        $firstSpend = Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid)
            ->orderBy('paid_at')
            ->value('paid_at');

        $sessionIds = MemberChatInbox::query()->where('user_id', $member->id)->pluck('session_id');
        $firstInbound = $sessionIds->isEmpty()
            ? null
            : ChatMessage::withTrashed()
                ->whereIn('session_id', $sessionIds)
                ->where(fn ($q) => $q->whereNull('sender_id')->orWhere('sender_id', '!=', $member->id))
                ->where('content_type', '!=', MessageContentType::System)
                ->orderBy('created_at')
                ->value('created_at');

        return [
            'hours_to_onboarding_complete' => $hours($onboardingAt instanceof Carbon ? $onboardingAt : ($onboardingAt ? Carbon::parse($onboardingAt) : null)),
            'hours_to_first_session' => $hours($firstSession instanceof Carbon ? $firstSession : ($firstSession ? Carbon::parse($firstSession) : null)),
            'hours_to_first_match' => $hours($firstMatch instanceof Carbon ? $firstMatch : ($firstMatch ? Carbon::parse($firstMatch) : null)),
            'hours_to_first_message' => $hours($firstMessage instanceof Carbon ? $firstMessage : ($firstMessage ? Carbon::parse($firstMessage) : null)),
            'hours_to_first_inbound_reply' => $hours($firstInbound instanceof Carbon ? $firstInbound : ($firstInbound ? Carbon::parse($firstInbound) : null)),
            'hours_to_first_spend' => $hours($firstSpend instanceof Carbon ? $firstSpend : ($firstSpend ? Carbon::parse($firstSpend) : null)),
        ];
    }

    /** @return array<string, mixed> */
    private function buildChatBehavior(User $member, ?Carbon $since): array
    {
        $sentQ = ChatMessage::withTrashed()
            ->where('sender_id', $member->id)
            ->where('content_type', '!=', MessageContentType::System);
        if ($since !== null) {
            $sentQ->where('created_at', '>=', $since);
        }
        $messagesSent = (clone $sentQ)->count();

        $sessionIds = MemberChatInbox::query()->where('user_id', $member->id)->pluck('session_id');
        $messagesReceived = 0;
        if ($sessionIds->isNotEmpty()) {
            $recvQ = ChatMessage::withTrashed()
                ->whereIn('session_id', $sessionIds)
                ->where(fn ($q) => $q->whereNull('sender_id')->orWhere('sender_id', '!=', $member->id))
                ->where('content_type', '!=', MessageContentType::System);
            if ($since !== null) {
                $recvQ->where('created_at', '>=', $since);
            }
            $messagesReceived = $recvQ->count();
        }

        $inboxQ = MemberChatInbox::query()->where('user_id', $member->id);
        if ($since !== null) {
            $inboxQ->where(function ($q) use ($since): void {
                $q->where('last_message_at', '>=', $since)->orWhere('created_at', '>=', $since);
            });
        }
        $threads = (clone $inboxQ)->count();
        $activeSessions = MemberChatInbox::query()->where('user_id', $member->id)->where('is_active', true)->count();
        $pinnedSessions = MemberChatInbox::query()->where('user_id', $member->id)->whereNotNull('pinned_at')->count();

        $byLine = (clone $inboxQ)
            ->select('product_line', DB::raw('COUNT(*) as count'))
            ->groupBy('product_line')
            ->pluck('count', 'product_line')
            ->mapWithKeys(fn ($count, $line) => [
                $line instanceof ChatProductLine ? $line->value : (string) $line => (int) $count,
            ])
            ->all();
        foreach (ChatProductLine::cases() as $line) {
            $byLine[$line->value] ??= 0;
        }

        // Threads where partner sent at least one message after member's first message.
        $replyAttractiveness = null;
        if ($threads > 0 && $sessionIds->isNotEmpty()) {
            $windowSessionIds = (clone $inboxQ)->pluck('session_id');
            $withReply = 0;
            foreach ($windowSessionIds->chunk(100) as $chunk) {
                $withReply += ChatMessage::withTrashed()
                    ->whereIn('session_id', $chunk)
                    ->where(fn ($q) => $q->whereNull('sender_id')->orWhere('sender_id', '!=', $member->id))
                    ->where('content_type', '!=', MessageContentType::System)
                    ->distinct('session_id')
                    ->count('session_id');
            }
            $replyAttractiveness = round(($withReply / max(1, $windowSessionIds->count())) * 100, 1);
        }

        $perThread = $threads > 0 ? round($messagesSent / $threads, 1) : null;

        return [
            'messages_sent' => $messagesSent,
            'messages_received' => $messagesReceived,
            'threads' => $threads,
            'avg_messages_per_thread' => $perThread,
            'reply_attractiveness' => $replyAttractiveness,
            'active_sessions' => $activeSessions,
            'pinned_sessions' => $pinnedSessions,
            'sessions_by_product_line' => $byLine,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $features
     * @return array<string, mixed>
     */
    private function buildEconomyBehavior(User $member, ?Carbon $since, array $features): array
    {
        $paidQuery = Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid);

        $isPayer = (clone $paidQuery)->exists();
        $lifetimePurchased = (int) (clone $paidQuery)->sum('amount_irr');

        $lifetimeGrantedDays = (int) MemberSubscription::query()
            ->where('user_id', $member->id)
            ->where('source', SubscriptionSource::Reward)
            ->get()
            ->sum(static fn (MemberSubscription $row): int => (int) (($row->meta['days'] ?? 0)));

        $windowPaid = clone $paidQuery;
        if ($since !== null) {
            $windowPaid->where('paid_at', '>=', $since);
        }
        $windowPurchased = (int) $windowPaid->sum('amount_irr');

        $quotaUsed = (int) PlanQuotaUsage::query()
            ->where('user_id', $member->id)
            ->sum('used');

        $firstPayment = (clone $paidQuery)->orderBy('paid_at')->value('paid_at');
        $lastPayment = (clone $paidQuery)->orderByDesc('paid_at')->value('paid_at');

        $topFeature = collect($features)
            ->sortByDesc(fn (array $f) => (int) ($f['window_count'] ?? 0))
            ->first();

        return [
            'is_payer' => $isPayer,
            'lifetime_purchased_irr' => $lifetimePurchased,
            'lifetime_granted_plan_days' => $lifetimeGrantedDays,
            'lifetime_quota_used' => $quotaUsed,
            'window_purchased_irr' => $windowPurchased,
            'first_payment_at' => $firstPayment?->toIso8601String(),
            'last_payment_at' => $lastPayment?->toIso8601String(),
            'top_feature' => ($topFeature !== null && ($topFeature['window_count'] ?? 0) > 0)
                ? $topFeature['key']
                : null,
        ];
    }

    /** @return array<string, int> */
    private function buildTrust(User $member): array
    {
        return [
            'reports_filed' => UserReport::query()->where('reporter_id', $member->id)->count(),
            'reports_received' => UserReport::query()->where('reported_user_id', $member->id)->count(),
            'open_reports' => UserReport::query()
                ->where('reported_user_id', $member->id)
                ->where('status', ReportStatus::Open)
                ->count(),
            'blocks_given' => MemberBlock::query()
                ->where('blocker_id', $member->id)
                ->where('scope', BlockScope::Global)
                ->count(),
            'blocks_received' => MemberBlock::query()
                ->where('blocked_user_id', $member->id)
                ->where('scope', BlockScope::Global)
                ->count(),
        ];
    }

    /** @return array<string, mixed> */
    private function buildChatRequests(User $member, ?Carbon $since): array
    {
        $buildSide = function (string $side) use ($member, $since): array {
            $q = ChatSession::query()->where('product_line', ChatProductLine::DirectRequest);
            if ($side === 'outgoing') {
                $q->where('initiator_id', $member->id);
            } else {
                $q->where('recipient_id', $member->id);
            }
            if ($since !== null) {
                $q->where('created_at', '>=', $since);
            }

            $byStatus = (clone $q)
                ->select('request_status', DB::raw('COUNT(*) as count'))
                ->groupBy('request_status')
                ->pluck('count', 'request_status')
                ->mapWithKeys(fn ($count, $status) => [
                    $status instanceof ChatRequestStatus ? $status->value : (string) $status => (int) $count,
                ])
                ->all();

            foreach (ChatRequestStatus::cases() as $status) {
                $byStatus[$status->value] ??= 0;
            }

            return [
                'total' => array_sum($byStatus),
                'by_status' => $byStatus,
            ];
        };

        return [
            'outgoing' => $buildSide('outgoing'),
            'incoming' => $buildSide('incoming'),
        ];
    }

    /** @return array<string, mixed> */
    private function buildEngagementTier(User $member): array
    {
        $since = now()->subDays(7);
        $msgs = ChatMessage::withTrashed()
            ->where('sender_id', $member->id)
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $since)
            ->count();
        $likes = MemberLike::query()
            ->where('liker_id', $member->id)
            ->where('created_at', '>=', $since)
            ->count();
        $score = $msgs + $likes;

        $tier = match (true) {
            $score === 0 => 'lurker',
            $score <= 3 => 'light',
            $score <= 15 => 'core',
            default => 'power',
        };

        return [
            'window' => 'last_7d',
            'tier' => $tier,
            'score' => $score,
            'messages' => $msgs,
            'likes' => $likes,
        ];
    }
}
