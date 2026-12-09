<?php

namespace App\Services\Admin;

use App\Enums\AiOnboardingSessionStatus;
use App\Enums\BlockScope;
use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\PaymentStatus;
use App\Enums\PlanFeatureKey;
use App\Enums\ReferralStatus;
use App\Enums\ReportStatus;
use App\Enums\SubscriptionSource;
use App\Enums\VerificationStatus;
use App\Exceptions\BusinessRuleException;
use App\Services\Referral\ReferralMilestoneService;
use App\Http\Resources\Admin\AdminMemberChatMessageResource;
use App\Http\Resources\Admin\AdminMemberInsightsResource;
use App\Http\Resources\Admin\AdminMemberLikeResource;
use App\Http\Resources\Admin\AdminMemberProfileViewResource;
use App\Http\Resources\Admin\AdminMemberSessionRowResource;
use App\Http\Resources\AdminReportResource;
use App\Http\Resources\PaymentResource;
use App\Models\AiOnboardingSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\MemberChatInbox;
use App\Models\MemberLike;
use App\Models\MemberMatchHistory;
use App\Models\MemberProfileView;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Models\RandomMatchQueueEntry;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Plan\PlanGateService;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminMemberInsightsService
{
    private const CACHE_TTL_SECONDS = 60;

    public function __construct(
        private readonly PlanGateService $planGate,
    ) {}

    public function insights(User $member): AdminMemberInsightsResource
    {
        $payload = Cache::remember(
            "admin:member_insights:{$member->id}",
            self::CACHE_TTL_SECONDS,
            fn () => $this->buildInsights($member),
        );

        return new AdminMemberInsightsResource($payload);
    }

    public function section(User $member, string $section): array
    {
        return Cache::remember(
            "admin:member_insights:{$member->id}:{$section}",
            self::CACHE_TTL_SECONDS,
            fn () => $this->buildSection($member, $section),
        );
    }

    /** @return array<string, mixed> */
    public function engagementFor(User $member): array
    {
        return $this->section($member, 'engagement')['engagement'];
    }

    /**
     * @return array{funnel: array<string, string|null>, funnel_states: array<string, string|null>}
     */
    public function funnelFor(User $member): array
    {
        $cached = Cache::remember(
            "admin:member_insights:{$member->id}:funnel",
            self::CACHE_TTL_SECONDS,
            fn () => $this->buildFunnelInsights($member),
        );

        return $cached;
    }

    /** @return array<string, mixed> */
    private function buildSection(User $member, string $section): array
    {
        $member->loadMissing(['referrer']);

        return match ($section) {
            'engagement' => ['engagement' => $this->buildEngagementInsights($member)],
            'economy' => ['economy' => $this->buildEconomyInsights($member)],
            'referrals' => ['referrals' => $this->buildReferralInsights($member)],
            'matching' => [
                'matching' => $this->buildMatchingInsights($member),
                'discovery' => $this->buildDiscoveryInsights($member),
            ],
            'trust' => ['trust' => $this->buildTrustInsights($member)],
            default => throw new \InvalidArgumentException("Unknown insights section: {$section}"),
        };
    }

    /** @return array<string, mixed> */
    private function buildInsights(User $member): array
    {
        $member->loadMissing(['referrer']);

        $funnelPayload = $this->buildFunnelInsights($member);

        return [
            'engagement' => $this->buildEngagementInsights($member),
            'funnel' => $funnelPayload['funnel'],
            'funnel_states' => $funnelPayload['funnel_states'],
            'economy' => $this->buildEconomyInsights($member),
            'matching' => $this->buildMatchingInsights($member),
            'discovery' => $this->buildDiscoveryInsights($member),
            'referrals' => $this->buildReferralInsights($member),
            'trust' => $this->buildTrustInsights($member),
        ];
    }

    /** @return array<string, mixed> */
    private function buildEngagementInsights(User $member): array
    {
        $now = now();
        $createdAt = $member->created_at;
        $lastActiveAt = $member->last_active_at;

        $inboxQuery = MemberChatInbox::query()->where('user_id', $member->id);
        $totalSessions = (clone $inboxQuery)->count();
        $activeSessions = (clone $inboxQuery)->where('is_active', true)->count();
        $pinnedSessions = (clone $inboxQuery)->whereNotNull('pinned_at')->count();

        $sessionsByProductLine = (clone $inboxQuery)
            ->select('product_line', DB::raw('COUNT(*) as count'))
            ->groupBy('product_line')
            ->pluck('count', 'product_line')
            ->mapWithKeys(fn ($count, $line) => [
                $line instanceof ChatProductLine ? $line->value : (string) $line => (int) $count,
            ])
            ->all();

        foreach (ChatProductLine::cases() as $line) {
            $sessionsByProductLine[$line->value] ??= 0;
        }

        $sessionIds = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->pluck('session_id');

        $messagesSent = ChatMessage::withTrashed()
            ->where('sender_id', $member->id)
            ->count();

        $messagesReceived = $sessionIds->isEmpty()
            ? 0
            : ChatMessage::withTrashed()
                ->whereIn('session_id', $sessionIds)
                ->where(function ($q) use ($member): void {
                    $q->whereNull('sender_id')
                        ->orWhere('sender_id', '!=', $member->id);
                })
                ->count();

        return [
            'days_since_signup' => $createdAt ? (int) $createdAt->diffInDays($now) : null,
            'days_since_last_active' => $lastActiveAt ? (int) $lastActiveAt->diffInDays($now) : null,
            'is_active_7d' => $lastActiveAt !== null && $lastActiveAt->gte($now->copy()->subDays(7)),
            'is_active_30d' => $lastActiveAt !== null && $lastActiveAt->gte($now->copy()->subDays(30)),
            'total_sessions' => $totalSessions,
            'active_sessions' => $activeSessions,
            'sessions_by_product_line' => $sessionsByProductLine,
            'messages_sent' => $messagesSent,
            'messages_received' => $messagesReceived,
            'pinned_sessions' => $pinnedSessions,
        ];
    }

    /** @return array{funnel: array<string, string|null>, funnel_states: array<string, string|null>} */
    private function buildFunnelInsights(User $member): array
    {
        $profileBonusAt = MemberSubscription::query()
            ->where('user_id', $member->id)
            ->where('source', SubscriptionSource::Reward)
            ->get()
            ->filter(fn (MemberSubscription $row): bool => ($row->meta['reward_reason'] ?? null) === 'profile_completion')
            ->sortBy('created_at')
            ->first()?->created_at;

        $verificationBonusAt = MemberSubscription::query()
            ->where('user_id', $member->id)
            ->where('source', SubscriptionSource::Reward)
            ->get()
            ->filter(fn (MemberSubscription $row): bool => ($row->meta['reward_reason'] ?? null) === 'verification')
            ->sortBy('created_at')
            ->first()?->created_at;

        $firstSpendAt = Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid)
            ->orderBy('paid_at')
            ->value('paid_at');

        $onboardingStartedAt = AiOnboardingSession::query()
            ->where('user_id', $member->id)
            ->orderBy('created_at')
            ->value('created_at');

        $completedSessionAt = AiOnboardingSession::query()
            ->where('user_id', $member->id)
            ->where('status', AiOnboardingSessionStatus::Completed)
            ->orderByDesc('updated_at')
            ->value('updated_at');

        $latestSession = AiOnboardingSession::query()
            ->where('user_id', $member->id)
            ->orderByDesc('id')
            ->first();

        $onboardingCompletedAt = $member->onboarding_completed
            ? ($completedSessionAt ?? $profileBonusAt)
            : null;

        $onboardingAbandonedAt = (! $member->onboarding_completed
            && $latestSession?->status === AiOnboardingSessionStatus::Abandoned)
            ? $latestSession->updated_at
            : null;

        $onboardingState = $member->onboarding_completed
            ? 'completed'
            : ($onboardingAbandonedAt !== null ? 'abandoned' : ($onboardingStartedAt !== null ? 'pending' : 'pending'));

        $verificationRejectedAt = $member->verification_rejected_at;

        $funnel = [
            'signed_up' => $member->created_at?->toIso8601String(),
            'ai_onboarding_started' => $onboardingStartedAt?->toIso8601String(),
            'onboarding_completed' => $onboardingCompletedAt?->toIso8601String(),
            'onboarding_abandoned' => $onboardingAbandonedAt?->toIso8601String(),
            'profile_completion_bonus_granted' => $profileBonusAt?->toIso8601String(),
            'verification_rejected' => $verificationRejectedAt?->toIso8601String(),
            'verified' => $member->verification_status === VerificationStatus::Verified
                ? ($verificationBonusAt?->toIso8601String())
                : null,
            'first_random_match' => $this->firstSessionAt($member, ChatProductLine::RandomMatch),
            'first_direct_request' => $this->firstSessionAt($member, ChatProductLine::DirectRequest),
            'first_direct_chat' => $this->firstSessionAt($member, ChatProductLine::DirectChat),
            'first_anonymous_link' => $this->firstSessionAt($member, ChatProductLine::AnonymousLink),
            'first_coin_spend' => $firstSpendAt?->toIso8601String(),
            'referral_qualified' => $member->referral_qualified_at?->toIso8601String(),
        ];

        $funnelStates = [
            'signed_up' => $funnel['signed_up'] !== null ? 'completed' : 'pending',
            'ai_onboarding_started' => $funnel['ai_onboarding_started'] !== null ? 'completed' : 'pending',
            'onboarding_completed' => $onboardingState,
            'onboarding_abandoned' => $onboardingAbandonedAt !== null ? 'abandoned' : null,
            'profile_completion_bonus_granted' => $funnel['profile_completion_bonus_granted'] !== null ? 'completed' : 'pending',
            'verification_rejected' => $verificationRejectedAt !== null ? 'rejected' : null,
            'verified' => $member->verification_status === VerificationStatus::Verified ? 'completed' : 'pending',
            'first_random_match' => $funnel['first_random_match'] !== null ? 'completed' : 'pending',
            'first_direct_request' => $funnel['first_direct_request'] !== null ? 'completed' : 'pending',
            'first_direct_chat' => $funnel['first_direct_chat'] !== null ? 'completed' : 'pending',
            'first_anonymous_link' => $funnel['first_anonymous_link'] !== null ? 'completed' : 'pending',
            'first_coin_spend' => $funnel['first_coin_spend'] !== null ? 'completed' : 'pending',
            'referral_qualified' => $funnel['referral_qualified'] !== null ? 'completed' : 'pending',
        ];

        return [
            'funnel' => $funnel,
            'funnel_states' => $funnelStates,
        ];
    }

    private function firstSessionAt(User $member, ChatProductLine $productLine): ?string
    {
        $one = ChatSession::query()
            ->where('product_line', $productLine)
            ->where('member_one_id', $member->id)
            ->orderByRaw('COALESCE(started_at, created_at) ASC')
            ->first();

        $two = ChatSession::query()
            ->where('product_line', $productLine)
            ->where('member_two_id', $member->id)
            ->orderByRaw('COALESCE(started_at, created_at) ASC')
            ->first();

        $recipient = ChatSession::query()
            ->where('product_line', $productLine)
            ->where('recipient_id', $member->id)
            ->orderByRaw('COALESCE(started_at, created_at) ASC')
            ->first();

        $candidates = collect([$one, $two, $recipient])
            ->filter()
            ->map(fn (ChatSession $s) => $s->started_at ?? $s->created_at)
            ->filter()
            ->sort()
            ->first();

        return $candidates?->toIso8601String();
    }

    /** @return array<string, mixed> */
    private function buildEconomyInsights(User $member): array
    {
        $snapshot = $this->planGate->snapshot($member);
        $payments = Payment::query()
            ->where('user_id', $member->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $subscriptions = MemberSubscription::query()
            ->with('plan')
            ->where('user_id', $member->id)
            ->orderByDesc('starts_at')
            ->orderByDesc('id')
            ->limit(20)
            ->get();

        $lifetimePurchasedIrr = (int) Payment::query()
            ->where('user_id', $member->id)
            ->where('status', PaymentStatus::Paid)
            ->sum('amount_irr');

        return [
            'current_plan' => $snapshot['subscription']['plan'],
            'subscription' => $snapshot['subscription'],
            'scheduled' => $snapshot['scheduled'],
            'remaining_quotas' => $snapshot['remaining_quotas'],
            'entitlements' => $snapshot['entitlements'],
            'lifetime_purchased_irr' => $lifetimePurchasedIrr,
            'payments' => $payments->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'status' => $payment->status?->value,
                'amount_irr' => $payment->amount_irr,
                'plan_price_id' => $payment->plan_price_id,
                'paid_at' => $payment->paid_at?->toIso8601String(),
                'created_at' => $payment->created_at?->toIso8601String(),
            ])->values()->all(),
            'subscriptions' => $subscriptions->map(fn (MemberSubscription $row): array => [
                'id' => $row->id,
                'plan_code' => $row->plan?->code,
                'status' => $row->status?->value,
                'source' => $row->source?->value,
                'starts_at' => $row->starts_at?->toIso8601String(),
                'ends_at' => $row->ends_at?->toIso8601String(),
                'duration' => $row->duration?->value,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function buildMatchingInsights(User $member): array
    {
        $queueJoins = RandomMatchQueueEntry::query()
            ->where('user_id', $member->id)
            ->count();

        $currentQueue = RandomMatchQueueEntry::query()
            ->where('user_id', $member->id)
            ->orderByDesc('joined_at')
            ->first();

        $totalMatches = MemberMatchHistory::query()
            ->where(fn ($q) => $q->where('user_a_id', $member->id)->orWhere('user_b_id', $member->id))
            ->count();

        $revealCount = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('product_line', ChatProductLine::RandomMatch)
            ->where('partner_visibility', 'Revealed')
            ->count();

        return [
            'queue_joins' => $queueJoins,
            'current_queue_status' => $currentQueue?->status?->value,
            'total_matches' => $totalMatches,
            'reveal_count' => $revealCount,
        ];
    }

    /** @return array<string, int> */
    private function buildDiscoveryInsights(User $member): array
    {
        return [
            'boost_days_remaining' => (int) ($this->planGate->remaining($member, PlanFeatureKey::DiscoveryBoostDays) ?? 0),
            'boost_active' => $member->boost_expires_at !== null && $member->boost_expires_at->isFuture(),
        ];
    }

    /** @return array<string, mixed> */
    private function buildReferralInsights(User $member): array
    {
        $referees = User::query()
            ->where('referred_by_id', $member->id)
            ->orderByDesc('created_at')
            ->limit(10)
            ->get(['id', 'display_name', 'referral_status', 'referral_qualified_at', 'created_at']);

        $invitesCount = User::query()->where('referred_by_id', $member->id)->count();
        $qualifiedCount = User::query()
            ->where('referred_by_id', $member->id)
            ->whereIn('referral_status', [ReferralStatus::Qualified, ReferralStatus::Rewarded])
            ->count();
        $rewardedCount = User::query()
            ->where('referred_by_id', $member->id)
            ->where('referral_status', ReferralStatus::Rewarded)
            ->count();

        $milestoneSummary = app(ReferralMilestoneService::class)->summary($member);

        return [
            'invites_count' => $invitesCount,
            'qualified_count' => $qualifiedCount,
            'rewarded_count' => $rewardedCount,
            'milestone_qualified_count' => $milestoneSummary['qualified_count'],
            'milestones' => $milestoneSummary['milestones'],
            'next_milestone' => $milestoneSummary['next_milestone'],
            'referees' => $referees->map(fn (User $u) => [
                'id' => $u->id,
                'display_name' => $u->display_name,
                'referral_status' => $u->referral_status?->value,
                'referral_qualified_at' => $u->referral_qualified_at?->toIso8601String(),
                'created_at' => $u->created_at?->toIso8601String(),
            ])->values()->all(),
        ];
    }

    /** @return array<string, int> */
    private function buildTrustInsights(User $member): array
    {
        return [
            'reports_filed_count' => UserReport::query()->where('reporter_id', $member->id)->count(),
            'reports_received_count' => UserReport::query()->where('reported_user_id', $member->id)->count(),
            'blocks_given_count' => MemberBlock::query()
                ->where('blocker_id', $member->id)
                ->where('scope', BlockScope::Global)
                ->count(),
            'blocks_received_count' => MemberBlock::query()
                ->where('blocked_user_id', $member->id)
                ->where('scope', BlockScope::Global)
                ->count(),
            'open_reports_count' => UserReport::query()
                ->where('reported_user_id', $member->id)
                ->where('status', ReportStatus::Open)
                ->count(),
        ];
    }

    /** @return AnonymousResourceCollection<int, AdminMemberSessionRowResource> */
    public function listSessions(User $member, int $perPage = 20): AnonymousResourceCollection
    {
        $perPage = min($perPage, 50);

        $paginator = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->with(['session', 'partner'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return AdminMemberSessionRowResource::collection($paginator);
    }

    /** @return AnonymousResourceCollection<int, PaymentResource> */
    public function listTransactions(User $member, int $perPage = 20): AnonymousResourceCollection
    {
        $perPage = min($perPage, 50);

        $paginator = Payment::query()
            ->where('user_id', $member->id)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage);

        return PaymentResource::collection($paginator);
    }

    /** @return AnonymousResourceCollection<int, AdminReportResource> */
    public function listReports(User $member, string $side, int $perPage = 20): AnonymousResourceCollection
    {
        $perPage = min($perPage, 50);

        $query = UserReport::query()
            ->with(['reporter', 'reportedUser'])
            ->orderByDesc('created_at');

        if ($side === 'filed') {
            $query->where('reporter_id', $member->id);
        } else {
            $query->where('reported_user_id', $member->id);
        }

        return AdminReportResource::collection($query->paginate($perPage));
    }

    public function invalidateCache(int $memberId): void
    {
        Cache::forget("admin:member_insights:{$memberId}");
        foreach (['engagement', 'economy', 'referrals', 'matching', 'trust', 'funnel'] as $section) {
            Cache::forget("admin:member_insights:{$memberId}:{$section}");
        }
        app(AdminMemberUserAnalyticsService::class)->invalidateCache($memberId);
    }

    /** @return AnonymousResourceCollection<int, AdminMemberLikeResource> */
    public function listLikes(User $member, string $side, int $perPage = 20): AnonymousResourceCollection
    {
        $perPage = min($perPage, 50);

        $query = MemberLike::query()->with(['liker', 'liked']);

        if ($side === 'sent') {
            $query->where('liker_id', $member->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id');
        } elseif ($side === 'received') {
            $query->where('liked_id', $member->id)
                ->orderByDesc('created_at')
                ->orderByDesc('id');
        } else {
            $query->where('liker_id', $member->id)
                ->whereNotNull('matched_at')
                ->orderByDesc('matched_at')
                ->orderByDesc('id');
        }

        return AdminMemberLikeResource::collection($query->paginate($perPage))
            ->additional(['summary' => $this->buildLikeSummary($member)]);
    }

    /**
     * @return array{
     *     sent: int,
     *     received: int,
     *     received_locked: int,
     *     received_unlocked: int,
     *     received_unlocked_paid: int,
     *     matched: int
     * }
     */
    private function buildLikeSummary(User $member): array
    {
        $sent = MemberLike::query()
            ->where('liker_id', $member->id)
            ->selectRaw('COUNT(*) as sent')
            ->selectRaw('COUNT(matched_at) as matched')
            ->first();

        $received = MemberLike::query()
            ->where('liked_id', $member->id)
            ->selectRaw('COUNT(*) as received')
            ->selectRaw('COUNT(CASE WHEN unlocked_at IS NULL THEN 1 END) as received_locked')
            ->selectRaw('COUNT(CASE WHEN unlocked_at IS NOT NULL THEN 1 END) as received_unlocked')
            ->first();

        return [
            'sent' => (int) ($sent->sent ?? 0),
            'received' => (int) ($received->received ?? 0),
            'received_locked' => (int) ($received->received_locked ?? 0),
            'received_unlocked' => (int) ($received->received_unlocked ?? 0),
            'received_unlocked_paid' => (int) ($received->received_unlocked ?? 0),
            'matched' => (int) ($sent->matched ?? 0),
        ];
    }

    /** @return AnonymousResourceCollection<int, AdminMemberProfileViewResource> */
    public function listProfileViews(User $member, string $side, int $perPage = 20): AnonymousResourceCollection
    {
        $perPage = min($perPage, 50);

        $query = MemberProfileView::query()->with(['viewer', 'viewed']);

        if ($side === 'sent') {
            $query->where('viewer_id', $member->id)
                ->orderByDesc('last_viewed_at')
                ->orderByDesc('id');
        } else {
            $query->where('viewed_id', $member->id)
                ->orderByDesc('last_viewed_at')
                ->orderByDesc('id');
        }

        return AdminMemberProfileViewResource::collection($query->paginate($perPage))
            ->additional(['summary' => $this->buildProfileViewSummary($member)]);
    }

    /**
     * @return array{
     *     sent: int,
     *     received: int,
     *     received_locked: int,
     *     received_unlocked: int,
     *     received_unlocked_paid: int
     * }
     */
    private function buildProfileViewSummary(User $member): array
    {
        $sent = MemberProfileView::query()
            ->where('viewer_id', $member->id)
            ->count();

        $received = MemberProfileView::query()
            ->where('viewed_id', $member->id)
            ->selectRaw('COUNT(*) as received')
            ->selectRaw('COUNT(CASE WHEN unlocked_at IS NULL THEN 1 END) as received_locked')
            ->selectRaw('COUNT(CASE WHEN unlocked_at IS NOT NULL THEN 1 END) as received_unlocked')
            ->first();

        return [
            'sent' => $sent,
            'received' => (int) ($received->received ?? 0),
            'received_locked' => (int) ($received->received_locked ?? 0),
            'received_unlocked' => (int) ($received->received_unlocked ?? 0),
            'received_unlocked_paid' => (int) ($received->received_unlocked ?? 0),
        ];
    }

    /** @return AnonymousResourceCollection<int, AdminMemberChatMessageResource> */
    public function listSessionMessages(
        User $member,
        ChatSession $session,
        int $perPage = 50,
        ?int $beforeId = null,
        ?int $afterId = null,
    ): AnonymousResourceCollection {
        $this->assertMemberOwnsSession($member, $session);

        $query = ChatMessage::withTrashed()
            ->where('session_id', $session->id)
            ->with(['sender']);

        if ($afterId !== null) {
            $messages = $query
                ->where('id', '>', $afterId)
                ->orderBy('id')
                ->limit($perPage)
                ->get();
        } elseif ($beforeId !== null) {
            $messages = $query
                ->where('id', '<', $beforeId)
                ->orderByDesc('id')
                ->limit($perPage)
                ->get()
                ->sortBy('id')
                ->values();
        } else {
            $messages = $query
                ->orderByDesc('id')
                ->limit($perPage)
                ->get()
                ->sortBy('id')
                ->values();
        }

        return AdminMemberChatMessageResource::collection($messages);
    }

    private function assertMemberOwnsSession(User $member, ChatSession $session): void
    {
        $inInbox = MemberChatInbox::query()
            ->where('user_id', $member->id)
            ->where('session_id', $session->id)
            ->exists();

        if ($inInbox || $session->includesUser($member) || $session->initiator_id === $member->id || $session->recipient_id === $member->id) {
            return;
        }

        throw new BusinessRuleException(
            'Session does not belong to this member.',
            ApiErrorCode::ChatNotParticipant,
        );
    }
}
