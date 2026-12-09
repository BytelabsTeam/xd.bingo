<?php

namespace App\Services\Admin\Concerns;

use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\Gender;
use App\Enums\MessageContentType;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\MemberLike;
use App\Models\MemberMatchHistory;
use App\Models\User;
use App\Models\UserActivityEvent;
use App\Services\Analytics\UserActivityEventRecorder;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Extended member-analytics builders (hourly activity, funnels, retention quality, tiers).
 *
 * @mixin \App\Services\Admin\AdminMemberAnalyticsService
 */
trait BuildsExtendedMemberAnalytics
{
    public const ANALYTICS_TIMEZONE = UserActivityEventRecorder::TIMEZONE;

    /** Tehran offset from UTC without DST (minutes). */
    private const TEHRAN_OFFSET_MINUTES = 210;

    /**
     * @return array<string, mixed>
     */
    private function buildHourlyActivity(): array
    {
        $windows = [
            'today' => now(self::ANALYTICS_TIMEZONE)->startOfDay()->utc(),
            'last_7d' => now()->subDays(7),
            'last_30d' => now()->subDays(30),
        ];

        $result = [
            'timezone' => self::ANALYTICS_TIMEZONE,
            'label' => 'engaged_users',
            'windows' => [],
        ];

        foreach ($windows as $key => $since) {
            $result['windows'][$key] = $this->hourlyActivityForWindow($since, includeDowHeatmap: $key !== 'today');
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    private function hourlyActivityForWindow(Carbon $since, bool $includeDowHeatmap): array
    {
        $genderByUser = $this->activeMemberGenderMap();

        $engagerHours = []; // "userId:hour" => true
        $engagerDowHours = []; // "userId:dow:hour" => true
        $volume = array_fill(0, 24, [
            'messages' => 0,
            'likes' => 0,
            'matches' => 0,
            'chat_starts' => 0,
        ]);
        $genderHours = array_fill(0, 24, [
            'Male' => [],
            'Female' => [],
            'Other' => [],
            'Unknown' => [],
        ]);
        $presenceHours = array_fill(0, 24, []);

        $markEngager = function (int $userId, Carbon $at) use (&$engagerHours, &$engagerDowHours, &$genderHours, $genderByUser): void {
            if (! isset($genderByUser[$userId])) {
                return;
            }
            $local = $at->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES);
            $hour = (int) $local->format('G');
            $dow = (int) $local->dayOfWeek; // 0=Sun
            $engagerHours["{$userId}:{$hour}"] = true;
            $engagerDowHours["{$userId}:{$dow}:{$hour}"] = true;
            $gender = $genderByUser[$userId];
            $genderHours[$hour][$gender][$userId] = true;
        };

        ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $since)
            ->whereIn('sender_id', $this->activeMembersQuery()->select('id'))
            ->select(['id', 'sender_id', 'created_at'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($markEngager, &$volume): void {
                foreach ($rows as $row) {
                    $at = Carbon::parse($row->created_at);
                    $hour = (int) $at->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->format('G');
                    $volume[$hour]['messages']++;
                    $markEngager((int) $row->sender_id, $at);
                }
            }, 'id');

        MemberLike::query()
            ->where('created_at', '>=', $since)
            ->whereIn('liker_id', $this->activeMembersQuery()->select('id'))
            ->select(['id', 'liker_id', 'created_at'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($markEngager, &$volume): void {
                foreach ($rows as $row) {
                    $at = Carbon::parse($row->created_at);
                    $hour = (int) $at->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->format('G');
                    $volume[$hour]['likes']++;
                    $markEngager((int) $row->liker_id, $at);
                }
            }, 'id');

        MemberMatchHistory::query()
            ->where('matched_at', '>=', $since)
            ->where(function ($q): void {
                $active = $this->activeMembersQuery()->select('id');
                $q->whereIn('user_a_id', $active)->orWhereIn('user_b_id', $active);
            })
            ->select(['id', 'user_a_id', 'user_b_id', 'matched_at'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($markEngager, &$volume, $genderByUser): void {
                foreach ($rows as $row) {
                    $at = Carbon::parse($row->matched_at);
                    $hour = (int) $at->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->format('G');
                    $volume[$hour]['matches']++;
                    foreach ([(int) $row->user_a_id, (int) $row->user_b_id] as $uid) {
                        if (isset($genderByUser[$uid])) {
                            $markEngager($uid, $at);
                        }
                    }
                }
            }, 'id');

        ChatSession::query()
            ->where(function ($q) use ($since): void {
                $q->where('started_at', '>=', $since)
                    ->orWhere(function ($q2) use ($since): void {
                        $q2->whereNull('started_at')->where('created_at', '>=', $since);
                    });
            })
            ->where(function ($q): void {
                $active = $this->activeMembersQuery()->select('id');
                $q->whereIn('initiator_id', $active)
                    ->orWhereIn('member_one_id', $active)
                    ->orWhereIn('member_two_id', $active);
            })
            ->select(['id', 'initiator_id', 'member_one_id', 'member_two_id', 'started_at', 'created_at'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($markEngager, &$volume, $genderByUser): void {
                foreach ($rows as $row) {
                    $at = Carbon::parse($row->started_at ?? $row->created_at);
                    $hour = (int) $at->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->format('G');
                    $volume[$hour]['chat_starts']++;
                    foreach ([(int) $row->initiator_id, (int) $row->member_one_id, (int) $row->member_two_id] as $uid) {
                        if ($uid > 0 && isset($genderByUser[$uid])) {
                            $markEngager($uid, $at);
                        }
                    }
                }
            }, 'id');

        UserActivityEvent::query()
            ->where('activity_hour', '>=', $since)
            ->whereIn('user_id', $this->activeMembersQuery()->select('id'))
            ->select(['id', 'user_id', 'activity_hour'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use (&$presenceHours, $genderByUser): void {
                foreach ($rows as $row) {
                    if (! isset($genderByUser[(int) $row->user_id])) {
                        continue;
                    }
                    $at = Carbon::parse($row->activity_hour);
                    $hour = (int) $at->copy()->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->format('G');
                    $presenceHours[$hour][(int) $row->user_id] = true;
                }
            }, 'id');

        $byHour = [];
        $peakHour = 0;
        $peakEngagers = 0;
        for ($h = 0; $h < 24; $h++) {
            $hourUsers = [];
            foreach (array_keys($engagerHours) as $key) {
                [$uid, $hourKey] = explode(':', (string) $key);
                if ((int) $hourKey === $h) {
                    $hourUsers[(int) $uid] = true;
                }
            }
            $engagers = count($hourUsers);
            $male = count($genderHours[$h]['Male']);
            $female = count($genderHours[$h]['Female']);
            $other = count($genderHours[$h]['Other']);
            $unknown = count($genderHours[$h]['Unknown']);
            $presence = count($presenceHours[$h]);

            $byHour[] = [
                'hour' => $h,
                'engagers' => $engagers,
                'Male' => $male,
                'Female' => $female,
                'Other' => $other,
                'Unknown' => $unknown,
                'presence_au' => $presence,
                'messages' => $volume[$h]['messages'],
                'likes' => $volume[$h]['likes'],
                'matches' => $volume[$h]['matches'],
                'chat_starts' => $volume[$h]['chat_starts'],
                'gender_gap' => abs($male - $female),
            ];

            if ($engagers > $peakEngagers) {
                $peakEngagers = $engagers;
                $peakHour = $h;
            }
        }

        $dowHeatmap = [];
        if ($includeDowHeatmap) {
            $cell = [];
            foreach (array_keys($engagerDowHours) as $key) {
                [, $dow, $hour] = explode(':', (string) $key);
                $cellKey = "{$dow}:{$hour}";
                $cell[$cellKey] = ($cell[$cellKey] ?? 0) + 1;
            }
            for ($dow = 0; $dow < 7; $dow++) {
                for ($h = 0; $h < 24; $h++) {
                    $dowHeatmap[] = [
                        'dow' => $dow,
                        'hour' => $h,
                        'engagers' => $cell["{$dow}:{$h}"] ?? 0,
                    ];
                }
            }
        }

        return [
            'by_hour' => $byHour,
            'dow_hour_heatmap' => $dowHeatmap,
            'peak_hour' => $peakHour,
            'peak_engagers' => $peakEngagers,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildSocialFunnel(): array
    {
        $since = now()->subDays(7);
        $activeTotal = (int) $this->activeMembersQuery()->count();
        $activeIds = $this->activeMembersQuery()->select('id');

        $likes = (int) MemberLike::query()
            ->where('created_at', '>=', $since)
            ->whereIn('liker_id', $activeIds)
            ->count();

        $uniqueLikers = (int) MemberLike::query()
            ->where('created_at', '>=', $since)
            ->whereIn('liker_id', $activeIds)
            ->distinct()
            ->count('liker_id');

        $matchedLikes = (int) MemberLike::query()
            ->where('created_at', '>=', $since)
            ->whereIn('liker_id', $activeIds)
            ->whereNotNull('matched_at')
            ->count();

        $matchSessionIds = MemberLike::query()
            ->where('matched_at', '>=', $since)
            ->whereNotNull('chat_session_id')
            ->whereIn('liker_id', $activeIds)
            ->pluck('chat_session_id')
            ->unique()
            ->values();

        $matchesWithMessage = 0;
        if ($matchSessionIds->isNotEmpty()) {
            $matchesWithMessage = (int) ChatMessage::withTrashed()
                ->where('content_type', '!=', MessageContentType::System)
                ->whereIn('session_id', $matchSessionIds)
                ->distinct()
                ->count('session_id');
        }

        $threadMessageCounts = ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $since)
            ->whereIn('session_id', ChatSession::query()
                ->where('product_line', ChatProductLine::DirectChat)
                ->where('created_at', '>=', $since)
                ->select('id'))
            ->select('session_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('session_id')
            ->pluck('cnt')
            ->map(fn ($v) => (int) $v)
            ->values()
            ->all();

        $medianDepth = self::medianNumber($threadMessageCounts);

        $replyLatencies = $this->sampleReplyLatenciesSeconds($since);
        $replyP50 = self::medianNumber($replyLatencies);

        return [
            'window' => 'last_7d',
            'likes' => $likes,
            'unique_likers' => $uniqueLikers,
            'like_rate' => self::percentSafe($uniqueLikers, $activeTotal),
            'matched_likes' => $matchedLikes,
            'like_to_match_percent' => self::percentSafe($matchedLikes, $likes),
            'match_sessions' => $matchSessionIds->count(),
            'matches_with_message' => $matchesWithMessage,
            'match_to_first_message_percent' => self::percentSafe($matchesWithMessage, $matchSessionIds->count()),
            'median_messages_per_thread' => $medianDepth,
            'reply_latency_p50_seconds' => $replyP50,
            'reply_latency_sample_size' => count($replyLatencies),
        ];
    }

    /**
     * @return list<float>
     */
    private function sampleReplyLatenciesSeconds(Carbon $since): array
    {
        $sessions = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectChat)
            ->where('created_at', '>=', $since)
            ->orderByDesc('id')
            ->limit(200)
            ->get(['id', 'member_one_id', 'member_two_id']);

        $latencies = [];
        foreach ($sessions as $session) {
            $first = ChatMessage::withTrashed()
                ->where('session_id', $session->id)
                ->where('content_type', '!=', MessageContentType::System)
                ->orderBy('created_at')
                ->first(['sender_id', 'created_at']);
            if ($first === null) {
                continue;
            }
            $reply = ChatMessage::withTrashed()
                ->where('session_id', $session->id)
                ->where('content_type', '!=', MessageContentType::System)
                ->where('sender_id', '!=', $first->sender_id)
                ->where('created_at', '>=', $first->created_at)
                ->orderBy('created_at')
                ->first(['created_at']);
            if ($reply === null) {
                continue;
            }
            $latencies[] = (float) Carbon::parse($first->created_at)->diffInSeconds(Carbon::parse($reply->created_at));
        }

        return $latencies;
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTimeToValue(): array
    {
        $cohortSince = now()->subDays(30);
        $users = $this->activeMembersQuery()
            ->where('created_at', '>=', $cohortSince)
            ->get(['id', 'created_at']);

        $userIds = $users->pluck('id');
        $ttfmHours = [];
        $ttfMatchHours = [];
        $day0Activated = 0;

        $firstMessages = ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->whereIn('sender_id', $userIds)
            ->select('sender_id', DB::raw('MIN(created_at) as first_at'))
            ->groupBy('sender_id')
            ->pluck('first_at', 'sender_id');

        $firstRequests = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectRequest)
            ->whereIn('initiator_id', $userIds)
            ->select('initiator_id', DB::raw('MIN(created_at) as first_at'))
            ->groupBy('initiator_id')
            ->pluck('first_at', 'initiator_id');

        $firstMatchesA = MemberMatchHistory::query()
            ->whereIn('user_a_id', $userIds)
            ->select('user_a_id', DB::raw('MIN(matched_at) as first_at'))
            ->groupBy('user_a_id')
            ->pluck('first_at', 'user_a_id');
        $firstMatchesB = MemberMatchHistory::query()
            ->whereIn('user_b_id', $userIds)
            ->select('user_b_id', DB::raw('MIN(matched_at) as first_at'))
            ->groupBy('user_b_id')
            ->pluck('first_at', 'user_b_id');

        $firstLikes = MemberLike::query()
            ->whereIn('liker_id', $userIds)
            ->select('liker_id', DB::raw('MIN(created_at) as first_at'))
            ->groupBy('liker_id')
            ->pluck('first_at', 'liker_id');

        foreach ($users as $user) {
            $uid = (int) $user->id;
            $signup = Carbon::parse($user->created_at);
            $signupEnd = $signup->copy()->endOfDay();

            $socialTimes = [];
            foreach ([$firstMessages[$uid] ?? null, $firstRequests[$uid] ?? null, $firstLikes[$uid] ?? null] as $ts) {
                if ($ts !== null) {
                    $socialTimes[] = Carbon::parse($ts);
                }
            }
            if ($socialTimes !== []) {
                $firstSocial = collect($socialTimes)->sort()->first();
                $ttfmHours[] = max(0, $signup->diffInSeconds($firstSocial) / 3600);
                if ($firstSocial->lte($signupEnd)) {
                    $day0Activated++;
                }
            }

            $matchA = $firstMatchesA[$uid] ?? null;
            $matchB = $firstMatchesB[$uid] ?? null;
            $matchTimes = array_filter([
                $matchA !== null ? Carbon::parse($matchA) : null,
                $matchB !== null ? Carbon::parse($matchB) : null,
            ]);
            if ($matchTimes !== []) {
                $firstMatch = collect($matchTimes)->sort()->first();
                $ttfMatchHours[] = max(0, $signup->diffInSeconds($firstMatch) / 3600);
            }
        }

        $cohortSize = $users->count();

        return [
            'cohort_window_days' => 30,
            'cohort_size' => $cohortSize,
            'ttfm_median_hours' => self::medianNumber($ttfmHours),
            'ttfm_sample_size' => count($ttfmHours),
            'ttf_match_median_hours' => self::medianNumber($ttfMatchHours),
            'ttf_match_sample_size' => count($ttfMatchHours),
            'day0_activation_percent' => self::percentSafe($day0Activated, $cohortSize),
            'day0_activated_count' => $day0Activated,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $hourlyLast7d
     * @return array<string, mixed>
     */
    private function buildMarketHealth(?array $hourlyLast7d = null): array
    {
        $since = now()->subDays(7);
        $genderCounts = $this->genderCounts();
        $activeMale = $genderCounts['Male'];
        $activeFemale = $genderCounts['Female'];

        $hourly = $hourlyLast7d ?? $this->hourlyActivityForWindow($since, includeDowHeatmap: false);
        $gapByHour = array_map(fn (array $row) => [
            'hour' => $row['hour'],
            'Male' => $row['Male'],
            'Female' => $row['Female'],
            'gap' => $row['gender_gap'],
        ], $hourly['by_hour']);

        $requests = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectRequest)
            ->where('created_at', '>=', $since)
            ->get(['initiator_id', 'recipient_id', 'request_status']);

        $genderByUser = $this->activeMemberGenderMap();

        $senderAccepted = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];
        $senderDecided = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];
        $recipientAccepted = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];
        $recipientDecided = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];
        $outbound = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];

        foreach ($requests as $req) {
            $senderG = $genderByUser[(int) $req->initiator_id] ?? 'Unknown';
            $recipientG = $genderByUser[(int) $req->recipient_id] ?? 'Unknown';
            $outbound[$senderG] = ($outbound[$senderG] ?? 0) + 1;

            $status = $req->request_status instanceof ChatRequestStatus
                ? $req->request_status
                : ChatRequestStatus::tryFrom((string) $req->request_status);

            $decided = in_array($status, [
                ChatRequestStatus::Accepted,
                ChatRequestStatus::Rejected,
                ChatRequestStatus::Expired,
            ], true);
            if (! $decided) {
                continue;
            }
            $senderDecided[$senderG]++;
            $recipientDecided[$recipientG]++;
            if ($status === ChatRequestStatus::Accepted) {
                $senderAccepted[$senderG]++;
                $recipientAccepted[$recipientG]++;
            }
        }

        $acceptanceBySenderGender = [];
        $acceptanceByRecipientGender = [];
        foreach (['Male', 'Female', 'Other', 'Unknown'] as $g) {
            $acceptanceBySenderGender[] = [
                'key' => $g,
                'acceptance_rate' => self::percentSafe($senderAccepted[$g], $senderDecided[$g]),
                'decided' => $senderDecided[$g],
            ];
            $acceptanceByRecipientGender[] = [
                'key' => $g,
                'acceptance_rate' => self::percentSafe($recipientAccepted[$g], $recipientDecided[$g]),
                'decided' => $recipientDecided[$g],
            ];
        }

        $freshCount = (int) $this->activeMembersQuery()
            ->where('created_at', '>=', $since)
            ->where('onboarding_completed', true)
            ->count();
        $discoverable = (int) $this->activeMembersQuery()
            ->where('onboarding_completed', true)
            ->count();

        return [
            'window' => 'last_7d',
            'gender_engagement_gap_by_hour' => $gapByHour,
            'request_acceptance_by_sender_gender' => $acceptanceBySenderGender,
            'request_acceptance_by_recipient_gender' => $acceptanceByRecipientGender,
            'outbound_pressure' => [
                'Male' => [
                    'requests' => $outbound['Male'],
                    'active' => $activeMale,
                    'per_active' => $activeMale > 0 ? round($outbound['Male'] / $activeMale, 2) : 0.0,
                ],
                'Female' => [
                    'requests' => $outbound['Female'],
                    'active' => $activeFemale,
                    'per_active' => $activeFemale > 0 ? round($outbound['Female'] / $activeFemale, 2) : 0.0,
                ],
            ],
            'fresh_supply_percent' => self::percentSafe($freshCount, $discoverable),
            'fresh_supply_count' => $freshCount,
            'discoverable_count' => $discoverable,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildRetentionQuality(): array
    {
        $cohortUsers = $this->activeMembersQuery()
            ->where('created_at', '>=', now()->subDays(21))
            ->where('created_at', '<', now()->subDays(8))
            ->get(['id', 'created_at']);

        $activityDaysByUser = $this->engagementActivityDaysByUser(
            $cohortUsers->pluck('id')->all(),
            now()->subDays(21),
        );

        $d1 = $d3 = $d7 = 0;
        $eligibleD1 = $eligibleD3 = $eligibleD7 = 0;
        foreach ($cohortUsers as $user) {
            $uid = (int) $user->id;
            $signupDay = Carbon::parse($user->created_at)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->toDateString();
            $days = $activityDaysByUser[$uid] ?? [];

            $check = function (int $offset) use ($signupDay, $days): bool {
                $target = Carbon::parse($signupDay)->addDays($offset)->toDateString();

                return isset($days[$target]);
            };

            if (Carbon::parse($user->created_at)->lte(now()->subDays(1))) {
                $eligibleD1++;
                if ($check(1)) {
                    $d1++;
                }
            }
            if (Carbon::parse($user->created_at)->lte(now()->subDays(3))) {
                $eligibleD3++;
                if ($check(3)) {
                    $d3++;
                }
            }
            if (Carbon::parse($user->created_at)->lte(now()->subDays(7))) {
                $eligibleD7++;
                if ($check(7)) {
                    $d7++;
                }
            }
        }

        // Reactivation: last_active within 7d, created >=21d ago, no engagement in [now-21d, now-7d).
        $reactivationCandidates = $this->activeMembersQuery()
            ->where('created_at', '<=', now()->subDays(21))
            ->where('last_active_at', '>=', now()->subDays(7))
            ->get(['id', 'last_active_at']);

        $quietUserIds = [];
        $candidateIds = $reactivationCandidates->pluck('id')->all();
        $recentEngagers = $this->usersWithEngagementBetween($candidateIds, now()->subDays(21), now()->subDays(7));
        foreach ($reactivationCandidates as $u) {
            if (! isset($recentEngagers[(int) $u->id])) {
                $quietUserIds[] = (int) $u->id;
            }
        }
        $reactivated = count($quietUserIds);
        $reactivationBase = (int) $this->activeMembersQuery()
            ->where('created_at', '<=', now()->subDays(21))
            ->count();

        $churnRisk = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', now()->subDays(14))
            ->where('last_active_at', '<', now()->subDays(7))
            ->count();

        return [
            'classic' => [
                'd1_percent' => self::percentSafe($d1, $eligibleD1),
                'd3_percent' => self::percentSafe($d3, $eligibleD3),
                'd7_percent' => self::percentSafe($d7, $eligibleD7),
                'd1_count' => $d1,
                'd3_count' => $d3,
                'd7_count' => $d7,
                'eligible_d1' => $eligibleD1,
                'eligible_d3' => $eligibleD3,
                'eligible_d7' => $eligibleD7,
            ],
            'reactivation_rate_7d' => self::percentSafe($reactivated, $reactivationBase),
            'reactivated_count' => $reactivated,
            'churn_risk_count' => $churnRisk,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function buildEngagementTiers(): array
    {
        $since = now()->subDays(7);
        $activeIds = $this->activeMembersQuery()->pluck('id');
        $total = $activeIds->count();

        $messageCounts = ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $since)
            ->whereIn('sender_id', $activeIds)
            ->select('sender_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('sender_id')
            ->pluck('cnt', 'sender_id');

        $likeCounts = MemberLike::query()
            ->where('created_at', '>=', $since)
            ->whereIn('liker_id', $activeIds)
            ->select('liker_id', DB::raw('COUNT(*) as cnt'))
            ->groupBy('liker_id')
            ->pluck('cnt', 'liker_id');

        $scores = [];
        $messageTotal = 0;
        foreach ($activeIds as $id) {
            $msgs = (int) ($messageCounts[$id] ?? 0);
            $likes = (int) ($likeCounts[$id] ?? 0);
            $scores[(int) $id] = $msgs + $likes;
            $messageTotal += $msgs;
        }

        $lurker = $light = $core = $power = 0;
        foreach ($scores as $score) {
            if ($score === 0) {
                $lurker++;
            } elseif ($score <= 3) {
                $light++;
            } elseif ($score <= 15) {
                $core++;
            } else {
                $power++;
            }
        }

        arsort($scores);
        $topN = max(1, (int) ceil($total * 0.1));
        $topIds = array_slice(array_keys($scores), 0, $topN);
        $topMessages = 0;
        foreach ($topIds as $id) {
            $topMessages += (int) ($messageCounts[$id] ?? 0);
        }

        return [
            'window' => 'last_7d',
            'tiers' => [
                ['key' => 'lurker', 'count' => $lurker, 'percent' => self::percentSafe($lurker, $total)],
                ['key' => 'light', 'count' => $light, 'percent' => self::percentSafe($light, $total)],
                ['key' => 'core', 'count' => $core, 'percent' => self::percentSafe($core, $total)],
                ['key' => 'power', 'count' => $power, 'percent' => self::percentSafe($power, $total)],
            ],
            'messages_from_top_10_percent' => self::percentSafe($topMessages, $messageTotal),
            'top_10_message_count' => $topMessages,
            'total_messages' => $messageTotal,
        ];
    }

    /**
     * @return array<int, string> user_id => gender key
     */
    private function activeMemberGenderMap(): array
    {
        return $this->activeMembersQuery()
            ->get(['id', 'gender'])
            ->mapWithKeys(function (User $u) {
                $g = $u->gender instanceof Gender ? $u->gender->value : ($u->gender === null || $u->gender === '' ? 'Unknown' : (string) $u->gender);
                if (! in_array($g, ['Male', 'Female', 'Other', 'Unknown'], true)) {
                    $g = 'Unknown';
                }

                return [(int) $u->id => $g];
            })
            ->all();
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array<string, true>>
     */
    private function engagementActivityDaysByUser(array $userIds, Carbon $since): array
    {
        if ($userIds === []) {
            return [];
        }

        $days = [];
        $mark = function (int $uid, $ts) use (&$days): void {
            $day = Carbon::parse($ts)->utc()->addMinutes(self::TEHRAN_OFFSET_MINUTES)->toDateString();
            $days[$uid][$day] = true;
        };

        ChatMessage::withTrashed()
            ->where('created_at', '>=', $since)
            ->whereIn('sender_id', $userIds)
            ->select(['id', 'sender_id', 'created_at'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($mark): void {
                foreach ($rows as $row) {
                    $mark((int) $row->sender_id, $row->created_at);
                }
            }, 'id');

        MemberLike::query()
            ->where('created_at', '>=', $since)
            ->whereIn('liker_id', $userIds)
            ->select(['id', 'liker_id', 'created_at'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($mark): void {
                foreach ($rows as $row) {
                    $mark((int) $row->liker_id, $row->created_at);
                }
            }, 'id');

        UserActivityEvent::query()
            ->where('activity_hour', '>=', $since)
            ->whereIn('user_id', $userIds)
            ->select(['id', 'user_id', 'activity_hour'])
            ->orderBy('id')
            ->chunkById(2000, function (Collection $rows) use ($mark): void {
                foreach ($rows as $row) {
                    $mark((int) $row->user_id, $row->activity_hour);
                }
            }, 'id');

        return $days;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, true>
     */
    private function usersWithEngagementBetween(array $userIds, Carbon $from, Carbon $to): array
    {
        if ($userIds === []) {
            return [];
        }

        $found = [];
        $ids = ChatMessage::withTrashed()
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('sender_id', $userIds)
            ->distinct()
            ->pluck('sender_id');
        foreach ($ids as $id) {
            $found[(int) $id] = true;
        }
        $ids = MemberLike::query()
            ->whereBetween('created_at', [$from, $to])
            ->whereIn('liker_id', $userIds)
            ->distinct()
            ->pluck('liker_id');
        foreach ($ids as $id) {
            $found[(int) $id] = true;
        }
        $ids = UserActivityEvent::query()
            ->whereBetween('activity_hour', [$from, $to])
            ->whereIn('user_id', $userIds)
            ->distinct()
            ->pluck('user_id');
        foreach ($ids as $id) {
            $found[(int) $id] = true;
        }

        return $found;
    }

    /**
     * @param  list<int|float>  $values
     */
    public static function medianNumber(array $values): ?float
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $mid = (int) floor(count($values) / 2);
        if (count($values) % 2 === 0) {
            return round(($values[$mid - 1] + $values[$mid]) / 2, 1);
        }

        return round((float) $values[$mid], 1);
    }
}
