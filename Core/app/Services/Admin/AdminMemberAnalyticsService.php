<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Enums\AiOnboardingSessionStatus;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Enums\ChatSessionStatus;
use App\Enums\Gender;
use App\Enums\LastSeenBucket;
use App\Enums\MessageContentType;
use App\Enums\PaymentStatus;
use App\Enums\ReferralStatus;
use App\Enums\ReportStatus;
use App\Enums\SubscriptionSource;
use App\Enums\TagAssignmentType;
use App\Enums\TagType;
use App\Enums\VerificationStatus;
use App\Http\Resources\Admin\AdminMemberAnalyticsResource;
use App\Models\AiOnboardingSession;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\City;
use App\Models\MemberBlock;
use App\Models\MemberChatInbox;
use App\Models\MemberMatchHistory;
use App\Models\MemberSubscription;
use App\Models\Payment;
use App\Models\PlanQuotaUsage;
use App\Models\Province;
use App\Models\User;
use App\Models\UserReport;
use App\Services\Admin\Concerns\BuildsExtendedMemberAnalytics;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminMemberAnalyticsService
{
    use BuildsExtendedMemberAnalytics;

    public const CACHE_KEY = 'admin:member_analytics:v4';

    public const CACHE_TTL_SECONDS = 900;

    public const GENDER_BALANCE_THRESHOLD = 70.0;

    /** @var list<string> */
    public const AGE_BUCKETS = ['under-16', '16-18', '18-24', '25-34', '35-44', '45+', 'unknown'];

    /** @var list<int> */
    public const RETENTION_WEEKS = [0, 1, 2, 4, 8];

    public const COHORT_WEEKS = 12;

    public function snapshot(): AdminMemberAnalyticsResource
    {
        $payload = Cache::remember(
            self::CACHE_KEY,
            self::CACHE_TTL_SECONDS,
            fn () => $this->buildSnapshot(),
        );

        return new AdminMemberAnalyticsResource($payload);
    }

    public function refresh(): AdminMemberAnalyticsResource
    {
        Cache::forget(self::CACHE_KEY);

        $payload = $this->buildSnapshot();
        Cache::put(self::CACHE_KEY, $payload, self::CACHE_TTL_SECONDS);

        return new AdminMemberAnalyticsResource($payload);
    }

    public function warm(): void
    {
        $this->refresh();
    }

    /** @return array<string, mixed> */
    public function buildSnapshot(): array
    {
        $generatedAt = now();

        $summary = $this->buildSummary();
        $demographics = $this->buildDemographics();
        $onboardingFunnel = $this->buildOnboardingFunnel();
        $profileCompleteness = $this->buildProfileCompleteness();
        $engagement = $this->buildEngagement();
        $retention = $this->buildRetention();
        $retentionQuality = $this->buildRetentionQuality();
        $socialInteractions = $this->buildSocialInteractions();
        $hourlyActivity = $this->buildHourlyActivity();
        $socialFunnel = $this->buildSocialFunnel();
        $timeToValue = $this->buildTimeToValue();
        $marketHealth = $this->buildMarketHealth($hourlyActivity['windows']['last_7d'] ?? null);
        $engagementTiers = $this->buildEngagementTiers();
        $monetization = $this->buildMonetization();
        $referral = $this->buildReferral();
        $trustModeration = $this->buildTrustModeration();

        return [
            'meta' => [
                'generated_at' => $generatedAt->toIso8601String(),
                'cached_at' => $generatedAt->toIso8601String(),
                'expires_at' => $generatedAt->copy()->addSeconds(self::CACHE_TTL_SECONDS)->toIso8601String(),
                'ttl_seconds' => self::CACHE_TTL_SECONDS,
            ],
            'summary' => $summary,
            'demographics' => $demographics,
            'onboarding_funnel' => $onboardingFunnel,
            'profile_completeness' => $profileCompleteness,
            'engagement' => $engagement,
            'hourly_activity' => $hourlyActivity,
            'retention' => array_merge($retention, $retentionQuality),
            'social_interactions' => $socialInteractions,
            'social_funnel' => $socialFunnel,
            'time_to_value' => $timeToValue,
            'market_health' => $marketHealth,
            'engagement_tiers' => $engagementTiers,
            'monetization' => $monetization,
            'referral' => $referral,
            'trust_moderation' => $trustModeration,
        ];
    }

    /**
     * @return Builder<User>
     */
    public function activeMembersQuery(): Builder
    {
        return User::query()
            ->where('is_admin', false)
            ->where('account_status', AccountStatus::Active)
            ->whereNull('deleted_at');
    }

    /**
     * Active members with base profile fields for demographics (name + age + city).
     *
     * @return Builder<User>
     */
    public function demographicsMembersQuery(): Builder
    {
        return $this->activeMembersQuery()
            ->whereNotNull('display_name')
            ->where('display_name', '!=', '')
            ->whereNotNull('birth_date')
            ->whereNotNull('city_id');
    }

    /**
     * @return Builder<User>
     */
    public function moderationMembersQuery(): Builder
    {
        return User::query()
            ->where('is_admin', false)
            ->where(function (Builder $q): void {
                $q->whereIn('account_status', [
                    AccountStatus::Suspended,
                    AccountStatus::Banned,
                    AccountStatus::Deleted,
                ])->orWhereNotNull('deleted_at');
            });
    }

    public static function percentSafe(float|int $numerator, float|int $denominator, int $precision = 1): float
    {
        if ($denominator == 0) {
            return 0.0;
        }

        return round(((float) $numerator / (float) $denominator) * 100, $precision);
    }

    public static function genderBalanceScore(int $male, int $female): float
    {
        if ($male === 0 && $female === 0) {
            return 0.0;
        }

        $min = min($male, $female);
        $max = max($male, $female);

        if ($max === 0) {
            return 0.0;
        }

        return round(($min / $max) * 100, 1);
    }

    public static function ageBucketFromBirthDate(?Carbon $birthDate): string
    {
        if ($birthDate === null) {
            return 'unknown';
        }

        $age = $birthDate->age;
        if ($age < 16) {
            return 'under-16';
        }
        if ($age < 18) {
            return '16-18';
        }
        if ($age <= 24) {
            return '18-24';
        }
        if ($age <= 34) {
            return '25-34';
        }
        if ($age <= 44) {
            return '35-44';
        }

        return '45+';
    }

    /**
     * Simple 0–100 score from boolean field flags (8 checks).
     *
     * @param  array{display_name: bool, gender: bool, birth_date: bool, location: bool, bio: bool, photo: bool, self_tags: bool, desired_tags: bool}  $flags
     */
    public static function profileCompletenessScore(array $flags): float
    {
        $keys = ['display_name', 'gender', 'birth_date', 'location', 'bio', 'photo', 'self_tags', 'desired_tags'];
        $done = 0;
        foreach ($keys as $key) {
            if (! empty($flags[$key])) {
                $done++;
            }
        }

        return round(($done / count($keys)) * 100, 1);
    }

    /** @return array<string, mixed> */
    private function buildSummary(): array
    {
        $total = (int) $this->activeMembersQuery()->count();
        $now = now();

        $genderCounts = $this->genderCounts();
        $male = $genderCounts['Male'];
        $female = $genderCounts['Female'];
        $balance = self::genderBalanceScore($male, $female);

        $onboardingCompleted = (int) $this->activeMembersQuery()->where('onboarding_completed', true)->count();
        $verified = (int) $this->activeMembersQuery()
            ->where('verification_status', VerificationStatus::Verified)
            ->count();

        $dau = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', $now->copy()->subDay())
            ->count();
        $wau = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', $now->copy()->subDays(7))
            ->count();
        $mau = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', $now->copy()->subDays(30))
            ->count();

        $matchedUserIds = $this->matchedActiveUserIds();
        $matchRate = self::percentSafe(count($matchedUserIds), $total);

        $payerIds = Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereIn('user_id', $this->activeMembersQuery()->select('id'))
            ->distinct()
            ->pluck('user_id');
        $payerConversion = self::percentSafe($payerIds->count(), $total);

        $eligibleRetention = $this->activeMembersQuery()
            ->where('created_at', '<=', $now->copy()->subDays(8))
            ->get(['id', 'created_at', 'last_active_at']);
        $retained7d = $eligibleRetention->filter(function (User $u): bool {
            if ($u->last_active_at === null || $u->created_at === null) {
                return false;
            }

            return $u->last_active_at->gte($u->created_at->copy()->addDays(7));
        })->count();
        $retention7d = self::percentSafe($retained7d, $eligibleRetention->count());

        return [
            'total_active_members' => $total,
            'gender_balance_score' => $balance,
            'gender_is_balanced' => $balance >= self::GENDER_BALANCE_THRESHOLD,
            'onboarding_completion_rate' => self::percentSafe($onboardingCompleted, $total),
            'dau' => $dau,
            'wau' => $wau,
            'mau' => $mau,
            'stickiness' => self::percentSafe($dau, $mau),
            'verified_percent' => self::percentSafe($verified, $total),
            'match_rate' => $matchRate,
            'payer_conversion' => $payerConversion,
            'retention_7d' => $retention7d,
        ];
    }

    /** @return array<string, mixed> */
    private function buildDemographics(): array
    {
        $total = (int) $this->demographicsMembersQuery()->count();
        $genderCounts = $this->genderCounts($this->demographicsMembersQuery());
        $balance = self::genderBalanceScore($genderCounts['Male'], $genderCounts['Female']);

        $gender = [];
        foreach (['Male', 'Female', 'Other', 'Unknown'] as $key) {
            $count = $genderCounts[$key];
            $gender[] = [
                'key' => $key,
                'count' => $count,
                'percent' => self::percentSafe($count, $total),
            ];
        }

        $users = $this->demographicsMembersQuery()->get(['id', 'gender', 'birth_date', 'province_id', 'city_id']);

        $ageBuckets = array_fill_keys(self::AGE_BUCKETS, 0);
        $ages = [];
        $genderByAge = [];
        foreach (self::AGE_BUCKETS as $bucket) {
            $genderByAge[$bucket] = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];
        }

        foreach ($users as $user) {
            $bucket = self::ageBucketFromBirthDate($user->birth_date);
            $ageBuckets[$bucket]++;
            $gKey = $user->gender?->value ?? 'Unknown';
            if (! isset($genderByAge[$bucket][$gKey])) {
                $gKey = 'Unknown';
            }
            $genderByAge[$bucket][$gKey]++;
            if ($user->birth_date !== null && $user->birth_date->age >= 16) {
                $ages[] = $user->birth_date->age;
            }
        }

        $ageBucketRows = [];
        foreach (self::AGE_BUCKETS as $bucket) {
            $ageBucketRows[] = [
                'key' => $bucket,
                'count' => $ageBuckets[$bucket],
                'percent' => self::percentSafe($ageBuckets[$bucket], $total),
            ];
        }

        $genderByAgeRows = [];
        foreach (self::AGE_BUCKETS as $bucket) {
            $genderByAgeRows[] = [
                'key' => $bucket,
                'Male' => $genderByAge[$bucket]['Male'],
                'Female' => $genderByAge[$bucket]['Female'],
                'Other' => $genderByAge[$bucket]['Other'],
                'Unknown' => $genderByAge[$bucket]['Unknown'],
            ];
        }

        sort($ages);
        $avgAge = $ages === [] ? null : round(array_sum($ages) / count($ages), 1);
        $medianAge = null;
        if ($ages !== []) {
            $mid = (int) floor(count($ages) / 2);
            $medianAge = count($ages) % 2 === 0
                ? round(($ages[$mid - 1] + $ages[$mid]) / 2, 1)
                : (float) $ages[$mid];
        }

        $provinceCounts = $this->demographicsMembersQuery()
            ->whereNotNull('province_id')
            ->select('province_id', DB::raw('COUNT(*) as count'))
            ->groupBy('province_id')
            ->orderByDesc('count')
            ->limit(10)
            ->get();
        $provinceNames = Province::query()
            ->whereIn('id', $provinceCounts->pluck('province_id'))
            ->pluck('name', 'id');
        $topProvinces = $provinceCounts->map(fn ($row) => [
            'key' => (string) ($provinceNames[$row->province_id] ?? $row->province_id),
            'id' => (int) $row->province_id,
            'count' => (int) $row->count,
            'percent' => self::percentSafe((int) $row->count, $total),
        ])->values()->all();

        $cityCounts = $this->demographicsMembersQuery()
            ->select('city_id', DB::raw('COUNT(*) as count'))
            ->groupBy('city_id')
            ->orderByDesc('count')
            ->limit(10)
            ->get();
        $cityNames = City::query()
            ->whereIn('id', $cityCounts->pluck('city_id'))
            ->pluck('name', 'id');
        $topCities = $cityCounts->map(fn ($row) => [
            'key' => (string) ($cityNames[$row->city_id] ?? $row->city_id),
            'id' => (int) $row->city_id,
            'count' => (int) $row->count,
            'percent' => self::percentSafe((int) $row->count, $total),
        ])->values()->all();

        return [
            'gender' => $gender,
            'gender_balance_score' => $balance,
            'gender_is_balanced' => $balance >= self::GENDER_BALANCE_THRESHOLD,
            'age_buckets' => $ageBucketRows,
            'avg_age' => $avgAge,
            'median_age' => $medianAge,
            'gender_by_age_bucket' => $genderByAgeRows,
            'top_provinces' => $topProvinces,
            'top_cities' => $topCities,
        ];
    }

    /** @return array<string, mixed> */
    private function buildOnboardingFunnel(): array
    {
        $signedUp = (int) $this->activeMembersQuery()->count();

        $startedIds = AiOnboardingSession::query()
            ->whereIn('user_id', $this->activeMembersQuery()->select('id'))
            ->distinct()
            ->pluck('user_id');
        $onboardingStarted = $startedIds->count();

        $completed = (int) $this->activeMembersQuery()->where('onboarding_completed', true)->count();

        $completedUserIds = $this->activeMembersQuery()
            ->where('onboarding_completed', true)
            ->pluck('id')
            ->flip();
        $latestSessions = $this->latestOnboardingSessionsByUser();
        $inProgress = 0;
        foreach ($latestSessions as $userId => $status) {
            if ($completedUserIds->has($userId)) {
                continue;
            }
            if ($status === AiOnboardingSessionStatus::InProgress->value) {
                $inProgress++;
            }
        }

        $interactedIds = MemberChatInbox::query()
            ->whereIn('user_id', $this->activeMembersQuery()->select('id'))
            ->distinct()
            ->pluck('user_id');
        $firstInteraction = $interactedIds->count();

        $steps = [
            ['key' => 'signed_up', 'count' => $signedUp],
            ['key' => 'onboarding_started', 'count' => $onboardingStarted],
            ['key' => 'onboarding_in_progress', 'count' => $inProgress],
            ['key' => 'onboarding_completed', 'count' => $completed],
            ['key' => 'first_interaction', 'count' => $firstInteraction],
        ];

        $previous = null;
        foreach ($steps as &$step) {
            $step['percent_of_total'] = self::percentSafe($step['count'], $signedUp);
            $step['percent_of_previous'] = $previous === null
                ? 100.0
                : self::percentSafe($step['count'], $previous);
            $previous = $step['count'];
        }
        unset($step);

        return [
            'steps' => $steps,
            'conversion_rates' => [
                'start_to_complete' => self::percentSafe($completed, $onboardingStarted),
                'signup_to_complete' => self::percentSafe($completed, $signedUp),
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function buildProfileCompleteness(): array
    {
        $users = $this->activeMembersQuery()->get([
            'id', 'display_name', 'gender', 'birth_date', 'province_id', 'city_id', 'bio', 'profile_hidden',
        ]);
        $total = $users->count();
        $ids = $users->pluck('id');

        $photoUsers = DB::table('user_profile_photos')
            ->whereIn('user_id', $ids)
            ->where('is_primary', true)
            ->distinct()
            ->pluck('user_id')
            ->flip();

        $selfTagUsers = DB::table('tag_user')
            ->whereIn('user_id', $ids)
            ->where('assignment_type', TagAssignmentType::Self->value)
            ->distinct()
            ->pluck('user_id')
            ->flip();

        $desiredTagUsers = DB::table('tag_user')
            ->whereIn('user_id', $ids)
            ->where('assignment_type', TagAssignmentType::Desired->value)
            ->distinct()
            ->pluck('user_id')
            ->flip();

        $buckets = ['0-25' => 0, '26-50' => 0, '51-75' => 0, '76-100' => 0];
        $scores = [];
        $hasPhoto = 0;
        $hasBio = 0;
        $profileHidden = 0;

        foreach ($users as $user) {
            $flags = [
                'display_name' => $user->display_name !== null && trim((string) $user->display_name) !== '',
                'gender' => $user->gender !== null,
                'birth_date' => $user->birth_date !== null,
                'location' => $user->province_id !== null && $user->city_id !== null,
                'bio' => $user->bio !== null && trim((string) $user->bio) !== '',
                'photo' => $photoUsers->has($user->id),
                'self_tags' => $selfTagUsers->has($user->id),
                'desired_tags' => $desiredTagUsers->has($user->id),
            ];
            $score = self::profileCompletenessScore($flags);
            $scores[] = $score;

            if ($score <= 25) {
                $buckets['0-25']++;
            } elseif ($score <= 50) {
                $buckets['26-50']++;
            } elseif ($score <= 75) {
                $buckets['51-75']++;
            } else {
                $buckets['76-100']++;
            }

            if ($flags['photo']) {
                $hasPhoto++;
            }
            if ($flags['bio']) {
                $hasBio++;
            }
            if ($user->profile_hidden) {
                $profileHidden++;
            }
        }

        sort($scores);
        $avgScore = $scores === [] ? 0.0 : round(array_sum($scores) / count($scores), 1);
        $medianScore = 0.0;
        if ($scores !== []) {
            $mid = (int) floor(count($scores) / 2);
            $medianScore = count($scores) % 2 === 0
                ? round(($scores[$mid - 1] + $scores[$mid]) / 2, 1)
                : (float) $scores[$mid];
        }

        $scoreBuckets = [];
        foreach ($buckets as $key => $count) {
            $scoreBuckets[] = [
                'key' => $key,
                'count' => $count,
                'percent' => self::percentSafe($count, $total),
            ];
        }

        $tagCoverage = [
            'self' => [],
            'desired' => [],
        ];
        foreach (TagType::collectableCases() as $type) {
            foreach ([TagAssignmentType::Self, TagAssignmentType::Desired] as $assignment) {
                $avg = 0.0;
                if ($total > 0) {
                    $counts = DB::table('tag_user')
                        ->join('tags', 'tags.id', '=', 'tag_user.tag_id')
                        ->whereIn('tag_user.user_id', $ids)
                        ->where('tag_user.assignment_type', $assignment->value)
                        ->where('tags.type', $type->value)
                        ->groupBy('tag_user.user_id')
                        ->selectRaw('COUNT(*) as c')
                        ->pluck('c');
                    $sum = $counts->sum();
                    $avg = round($sum / $total, 2);
                }
                $bucket = $assignment === TagAssignmentType::Self ? 'self' : 'desired';
                $tagCoverage[$bucket][$type->value] = $avg;
            }
        }

        return [
            'score_buckets' => $scoreBuckets,
            'avg_score' => $avgScore,
            'median_score' => $medianScore,
            'has_primary_photo' => [
                'count' => $hasPhoto,
                'percent' => self::percentSafe($hasPhoto, $total),
            ],
            'has_bio' => [
                'count' => $hasBio,
                'percent' => self::percentSafe($hasBio, $total),
            ],
            'profile_hidden' => [
                'count' => $profileHidden,
                'percent' => self::percentSafe($profileHidden, $total),
            ],
            'tag_coverage_matrix' => $tagCoverage,
        ];
    }

    /** @return array<string, mixed> */
    private function buildEngagement(): array
    {
        $total = (int) $this->activeMembersQuery()->count();
        $now = now();

        $active7d = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', $now->copy()->subDays(7))
            ->count();
        $active30d = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', $now->copy()->subDays(30))
            ->count();
        $inactive30d = $total - $active30d;

        $never = (int) $this->activeMembersQuery()->whereNull('last_active_at')->count();
        $recentlyActive = (int) $this->activeMembersQuery()
            ->where('last_active_at', '>=', $now->copy()->subDays(7))
            ->count();
        $weekAgo = (int) $this->activeMembersQuery()
            ->where('last_active_at', '<', $now->copy()->subDays(7))
            ->where('last_active_at', '>=', $now->copy()->subDays(14))
            ->count();
        $longAgo = (int) $this->activeMembersQuery()
            ->whereNotNull('last_active_at')
            ->where('last_active_at', '<', $now->copy()->subDays(14))
            ->count();

        $signupTrend = $this->activeMembersQuery()
            ->select(DB::raw("DATE(created_at) as date"), DB::raw('COUNT(*) as count'))
            ->groupBy(DB::raw('DATE(created_at)'))
            ->orderBy('date')
            ->get()
            ->map(fn ($row) => [
                'date' => (string) $row->date,
                'count' => (int) $row->count,
            ])
            ->values()
            ->all();

        $sessionCount = (int) MemberChatInbox::query()
            ->whereIn('user_id', $this->activeMembersQuery()->select('id'))
            ->count();
        $messagesSent = (int) ChatMessage::withTrashed()
            ->whereIn('sender_id', $this->activeMembersQuery()->select('id'))
            ->count();

        return [
            'active_7d' => [
                'count' => $active7d,
                'percent' => self::percentSafe($active7d, $total),
            ],
            'active_30d' => [
                'count' => $active30d,
                'percent' => self::percentSafe($active30d, $total),
            ],
            'inactive_30d_plus' => [
                'count' => $inactive30d,
                'percent' => self::percentSafe($inactive30d, $total),
            ],
            'last_seen_buckets' => [
                ['key' => LastSeenBucket::Recently->value, 'count' => $recentlyActive, 'percent' => self::percentSafe($recentlyActive, $total)],
                ['key' => LastSeenBucket::WeekAgo->value, 'count' => $weekAgo, 'percent' => self::percentSafe($weekAgo, $total)],
                ['key' => LastSeenBucket::LongAgo->value, 'count' => $longAgo, 'percent' => self::percentSafe($longAgo, $total)],
                ['key' => 'Never', 'count' => $never, 'percent' => self::percentSafe($never, $total)],
            ],
            'signup_trend' => $signupTrend,
            'avg_sessions_per_user' => $total > 0 ? round($sessionCount / $total, 2) : 0.0,
            'avg_messages_sent' => $total > 0 ? round($messagesSent / $total, 2) : 0.0,
        ];
    }

    /** @return array<string, mixed> */
    private function buildRetention(): array
    {
        $now = now()->startOfWeek();
        $cohorts = [];

        for ($i = self::COHORT_WEEKS - 1; $i >= 0; $i--) {
            $weekStart = $now->copy()->subWeeks($i);
            $weekEnd = $weekStart->copy()->addWeek();

            $cohortUsers = $this->activeMembersQuery()
                ->where('created_at', '>=', $weekStart)
                ->where('created_at', '<', $weekEnd)
                ->get(['id', 'created_at', 'last_active_at']);

            $cohortSize = $cohortUsers->count();
            $retention = [];
            foreach (self::RETENTION_WEEKS as $weekOffset) {
                if ($cohortSize === 0) {
                    $retention[(string) $weekOffset] = null;

                    continue;
                }
                // Week N retained if last_active_at >= signup + N weeks
                $retained = $cohortUsers->filter(function (User $u) use ($weekOffset): bool {
                    if ($u->last_active_at === null || $u->created_at === null) {
                        return false;
                    }

                    return $u->last_active_at->gte($u->created_at->copy()->addWeeks($weekOffset));
                })->count();
                $retention[(string) $weekOffset] = self::percentSafe($retained, $cohortSize);
            }

            $cohorts[] = [
                'week_start' => $weekStart->toDateString(),
                'cohort_size' => $cohortSize,
                'retention' => $retention,
            ];
        }

        return [
            'weeks' => self::RETENTION_WEEKS,
            'cohorts' => $cohorts,
        ];
    }

    /** @return array<string, mixed> */
    private function buildSocialInteractions(): array
    {
        $todayStart = now()->copy()->startOfDay();
        $weekStart = now()->copy()->subDays(7);

        $socialLines = [ChatProductLine::DirectRequest->value, ChatProductLine::DirectChat->value];

        $activeChatsToday = (int) ChatSession::query()
            ->whereIn('product_line', $socialLines)
            ->where('status', ChatSessionStatus::Active)
            ->where(function (Builder $q) use ($todayStart): void {
                $q->where('last_message_at', '>=', $todayStart)
                    ->orWhere('started_at', '>=', $todayStart);
            })
            ->count();

        $messagesToday = (int) ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $todayStart)
            ->whereIn('session_id', ChatSession::query()
                ->whereIn('product_line', $socialLines)
                ->select('id'))
            ->count();

        $chatRequestsToday = (int) ChatSession::query()
            ->where('product_line', ChatProductLine::DirectRequest)
            ->where('created_at', '>=', $todayStart)
            ->count();

        $directMessagesToday = (int) ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->where('created_at', '>=', $todayStart)
            ->whereIn('session_id', ChatSession::query()
                ->where('product_line', ChatProductLine::DirectChat)
                ->select('id'))
            ->count();

        $chatRequests = [
            'today' => $this->chatRequestMetrics($todayStart),
            'last_7d' => $this->chatRequestMetrics($weekStart),
            'all_time' => $this->chatRequestMetrics(null),
        ];

        $directChats = [
            'today' => $this->directChatMetrics($todayStart),
            'last_7d' => $this->directChatMetrics($weekStart),
            'all_time' => $this->directChatMetrics(null),
        ];

        $activeThreads7d = (int) ChatSession::query()
            ->where('product_line', ChatProductLine::DirectChat)
            ->where(function (Builder $q) use ($weekStart): void {
                $q->where('last_message_at', '>=', $weekStart)
                    ->orWhereIn('id', ChatMessage::withTrashed()
                        ->where('created_at', '>=', $weekStart)
                        ->where('content_type', '!=', MessageContentType::System)
                        ->select('session_id'));
            })
            ->count();

        foreach (['today', 'last_7d', 'all_time'] as $window) {
            $directChats[$window]['active_threads_7d'] = $activeThreads7d;
        }

        $completedIds = $this->activeMembersQuery()
            ->where('onboarding_completed', true)
            ->pluck('id');
        $completedCount = $completedIds->count();

        $sentRequestUserIds = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectRequest)
            ->whereIn('initiator_id', $completedIds)
            ->distinct()
            ->pluck('initiator_id');

        $openedDirectChatUserIds = ChatSession::query()
            ->where('product_line', ChatProductLine::DirectChat)
            ->where(function (Builder $q) use ($completedIds): void {
                $q->whereIn('member_one_id', $completedIds)
                    ->orWhereIn('member_two_id', $completedIds);
            })
            ->get(['member_one_id', 'member_two_id'])
            ->flatMap(fn (ChatSession $s) => array_filter([(int) $s->member_one_id, (int) $s->member_two_id]))
            ->unique()
            ->intersect($completedIds)
            ->values();

        $messageSenderIds = ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->whereIn('sender_id', $completedIds)
            ->whereIn('session_id', ChatSession::query()
                ->whereIn('product_line', $socialLines)
                ->select('id'))
            ->distinct()
            ->pluck('sender_id');

        return [
            'summary' => [
                'active_chats_today' => $activeChatsToday,
                'messages_today' => $messagesToday,
                'chat_requests_today' => $chatRequestsToday,
                'direct_messages_today' => $directMessagesToday,
            ],
            'chat_requests' => $chatRequests,
            'direct_chats' => $directChats,
            'post_onboarding' => [
                'completed_count' => $completedCount,
                'sent_chat_request_count' => $sentRequestUserIds->count(),
                'sent_chat_request_percent' => self::percentSafe($sentRequestUserIds->count(), $completedCount),
                'opened_direct_chat_count' => $openedDirectChatUserIds->count(),
                'opened_direct_chat_percent' => self::percentSafe($openedDirectChatUserIds->count(), $completedCount),
                'sent_message_count' => $messageSenderIds->count(),
                'sent_message_percent' => self::percentSafe($messageSenderIds->count(), $completedCount),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function chatRequestMetrics(?Carbon $since): array
    {
        $query = ChatSession::query()->where('product_line', ChatProductLine::DirectRequest);
        if ($since !== null) {
            $query->where('created_at', '>=', $since);
        }

        $sent = (int) (clone $query)->count();
        $statusRows = (clone $query)
            ->select('request_status', DB::raw('COUNT(*) as count'))
            ->groupBy('request_status')
            ->pluck('count', 'request_status');

        $byStatus = [];
        foreach (ChatRequestStatus::cases() as $status) {
            $byStatus[$status->value] = (int) ($statusRows[$status->value] ?? 0);
        }
        $nullStatus = (int) ($statusRows[null] ?? $statusRows[''] ?? 0);
        if ($nullStatus > 0) {
            $byStatus['Unknown'] = $nullStatus;
        }

        $accepted = $byStatus[ChatRequestStatus::Accepted->value] ?? 0;
        $rejected = $byStatus[ChatRequestStatus::Rejected->value] ?? 0;
        $expired = $byStatus[ChatRequestStatus::Expired->value] ?? 0;
        $decided = $accepted + $rejected + $expired;

        $uniqueSenders = (int) (clone $query)->whereNotNull('initiator_id')->distinct()->count('initiator_id');
        $uniqueRecipients = (int) (clone $query)->whereNotNull('recipient_id')->distinct()->count('recipient_id');

        return [
            'sent' => $sent,
            'by_status' => collect($byStatus)->map(fn (int $count, string $key) => [
                'key' => $key,
                'count' => $count,
                'percent' => self::percentSafe($count, $sent),
            ])->values()->all(),
            'acceptance_rate' => self::percentSafe($accepted, $decided),
            'unique_senders' => $uniqueSenders,
            'unique_recipients' => $uniqueRecipients,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function directChatMetrics(?Carbon $since): array
    {
        $sessionQuery = ChatSession::query()->where('product_line', ChatProductLine::DirectChat);
        if ($since !== null) {
            $sessionQuery->where('created_at', '>=', $since);
        }

        $newThreads = (int) (clone $sessionQuery)->count();

        $messageQuery = ChatMessage::withTrashed()
            ->where('content_type', '!=', MessageContentType::System)
            ->whereIn('session_id', ChatSession::query()
                ->where('product_line', ChatProductLine::DirectChat)
                ->select('id'));
        if ($since !== null) {
            $messageQuery->where('created_at', '>=', $since);
        }

        $messagesSent = (int) (clone $messageQuery)->count();
        $uniqueSenders = (int) (clone $messageQuery)->whereNotNull('sender_id')->distinct()->count('sender_id');

        return [
            'new_threads' => $newThreads,
            'messages_sent' => $messagesSent,
            'unique_senders' => $uniqueSenders,
        ];
    }

    /** @return array<string, mixed> */
    private function buildMonetization(): array
    {
        $total = (int) $this->activeMembersQuery()->count();
        $activeIds = $this->activeMembersQuery()->select('id');

        $payers = (int) Payment::query()
            ->where('status', PaymentStatus::Paid)
            ->whereIn('user_id', $activeIds)
            ->distinct()
            ->count('user_id');

        $usersWithQuota = (int) PlanQuotaUsage::query()
            ->whereIn('user_id', $activeIds)
            ->where('used', '>', 0)
            ->distinct()
            ->count('user_id');

        $quotaByFeature = PlanQuotaUsage::query()
            ->whereIn('user_id', $activeIds)
            ->where('used', '>', 0)
            ->select('feature_key', DB::raw('COUNT(*) as count'), DB::raw('SUM(used) as total_used'))
            ->groupBy('feature_key')
            ->orderByDesc('total_used')
            ->get()
            ->map(fn ($row) => [
                'key' => $row->feature_key instanceof \BackedEnum
                    ? $row->feature_key->value
                    : (string) $row->feature_key,
                'count' => (int) $row->count,
                'total_used' => (int) $row->total_used,
            ])
            ->values()
            ->all();

        $bonusRows = MemberSubscription::query()
            ->where('source', SubscriptionSource::Reward)
            ->whereIn('user_id', $activeIds)
            ->get(['meta']);

        $bonusCounts = [];
        foreach ($bonusRows as $row) {
            $reason = (string) (($row->meta['reward_reason'] ?? null) ?: 'reward');
            $bonusCounts[$reason] = ($bonusCounts[$reason] ?? 0) + 1;
        }

        $bonusGrants = [];
        foreach ($bonusCounts as $key => $count) {
            $bonusGrants[] = [
                'key' => $key,
                'count' => $count,
            ];
        }

        return [
            'payers_count' => $payers,
            'payer_conversion_percent' => self::percentSafe($payers, $total),
            'users_with_quota_usage' => $usersWithQuota,
            'quota_by_feature' => $quotaByFeature,
            'bonus_grants' => $bonusGrants,
        ];
    }

    /** @return array<string, mixed> */
    private function buildReferral(): array
    {
        $total = (int) $this->activeMembersQuery()->count();
        $referred = (int) $this->activeMembersQuery()->whereNotNull('referred_by_id')->count();
        $organic = $total - $referred;

        $statusCounts = $this->activeMembersQuery()
            ->whereNotNull('referral_status')
            ->select('referral_status', DB::raw('COUNT(*) as count'))
            ->groupBy('referral_status')
            ->pluck('count', 'referral_status');

        $funnel = [];
        foreach (ReferralStatus::cases() as $status) {
            $count = (int) ($statusCounts[$status->value] ?? 0);
            $funnel[] = [
                'key' => $status->value,
                'count' => $count,
                'percent' => self::percentSafe($count, $total),
            ];
        }

        $referrerInviteCounts = $this->activeMembersQuery()
            ->whereNotNull('referred_by_id')
            ->select('referred_by_id', DB::raw('COUNT(*) as count'))
            ->groupBy('referred_by_id')
            ->pluck('count');
        $avgInvites = $referrerInviteCounts->count() > 0
            ? round($referrerInviteCounts->avg(), 2)
            : 0.0;

        return [
            'organic' => [
                'count' => $organic,
                'percent' => self::percentSafe($organic, $total),
            ],
            'referred' => [
                'count' => $referred,
                'percent' => self::percentSafe($referred, $total),
            ],
            'funnel' => $funnel,
            'avg_invites_per_referrer' => $avgInvites,
        ];
    }

    /** @return array<string, mixed> */
    private function buildTrustModeration(): array
    {
        $suspended = (int) User::query()
            ->where('is_admin', false)
            ->where('account_status', AccountStatus::Suspended)
            ->whereNull('deleted_at')
            ->count();
        $banned = (int) User::query()
            ->where('is_admin', false)
            ->where('account_status', AccountStatus::Banned)
            ->whereNull('deleted_at')
            ->count();
        $deleted = (int) User::query()
            ->where('is_admin', false)
            ->where(function (Builder $q): void {
                $q->where('account_status', AccountStatus::Deleted)
                    ->orWhereNotNull('deleted_at');
            })
            ->count();

        $verificationRejected = (int) User::query()
            ->where('is_admin', false)
            ->whereNotNull('verification_rejected_at')
            ->count();

        $reportsByReason = UserReport::query()
            ->select('reason', DB::raw('COUNT(*) as count'))
            ->groupBy('reason')
            ->orderByDesc('count')
            ->get()
            ->map(fn ($row) => [
                'key' => (string) ($row->reason ?? 'Unknown'),
                'count' => (int) $row->count,
            ])
            ->values()
            ->all();

        $reportsByStatus = [];
        foreach (ReportStatus::cases() as $status) {
            $reportsByStatus[] = [
                'key' => $status->value,
                'count' => (int) UserReport::query()->where('status', $status)->count(),
            ];
        }

        $blocksGiven = (int) MemberBlock::query()->count();
        $blocksReceived = $blocksGiven;

        $deletionReasons = User::query()
            ->where('is_admin', false)
            ->whereNotNull('deletion_reason')
            ->where('deletion_reason', '!=', '')
            ->select('deletion_reason', DB::raw('COUNT(*) as count'))
            ->groupBy('deletion_reason')
            ->orderByDesc('count')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'key' => (string) $row->deletion_reason,
                'count' => (int) $row->count,
            ])
            ->values()
            ->all();

        $moderationTotal = $suspended + $banned + $deleted;

        return [
            'suspended' => $suspended,
            'banned' => $banned,
            'deleted' => $deleted,
            'verification_rejected' => $verificationRejected,
            'account_status_breakdown' => [
                ['key' => AccountStatus::Suspended->value, 'count' => $suspended, 'percent' => self::percentSafe($suspended, $moderationTotal)],
                ['key' => AccountStatus::Banned->value, 'count' => $banned, 'percent' => self::percentSafe($banned, $moderationTotal)],
                ['key' => AccountStatus::Deleted->value, 'count' => $deleted, 'percent' => self::percentSafe($deleted, $moderationTotal)],
            ],
            'reports_by_reason' => $reportsByReason,
            'reports_by_status' => $reportsByStatus,
            'blocks_given_total' => $blocksGiven,
            'blocks_received_total' => $blocksReceived,
            'deletion_reasons' => $deletionReasons,
        ];
    }

    /**
     * @param  Builder<User>|null  $query
     * @return array{Male: int, Female: int, Other: int, Unknown: int}
     */
    private function genderCounts(?Builder $query = null): array
    {
        $rows = ($query ?? $this->activeMembersQuery())
            ->select('gender', DB::raw('COUNT(*) as count'))
            ->groupBy('gender')
            ->pluck('count', 'gender');

        $counts = ['Male' => 0, 'Female' => 0, 'Other' => 0, 'Unknown' => 0];
        foreach ($rows as $gender => $count) {
            $key = $gender instanceof Gender ? $gender->value : ($gender === null || $gender === '' ? 'Unknown' : (string) $gender);
            if (! isset($counts[$key])) {
                $key = 'Unknown';
            }
            $counts[$key] += (int) $count;
        }

        return $counts;
    }

    /** @return list<int> */
    private function matchedActiveUserIds(): array
    {
        $activeIds = $this->activeMembersQuery()->pluck('id');

        $asA = MemberMatchHistory::query()
            ->whereIn('user_a_id', $activeIds)
            ->pluck('user_a_id');
        $asB = MemberMatchHistory::query()
            ->whereIn('user_b_id', $activeIds)
            ->pluck('user_b_id');

        return $asA->merge($asB)->unique()->values()->all();
    }

    /** @return array<int, string> user_id => status */
    private function latestOnboardingSessionsByUser(): array
    {
        $latestIds = AiOnboardingSession::query()
            ->whereIn('user_id', $this->activeMembersQuery()->select('id'))
            ->select('user_id', DB::raw('MAX(id) as max_id'))
            ->groupBy('user_id')
            ->pluck('max_id');

        return AiOnboardingSession::query()
            ->whereIn('id', $latestIds)
            ->get(['user_id', 'status'])
            ->mapWithKeys(fn (AiOnboardingSession $s) => [
                (int) $s->user_id => $s->status instanceof AiOnboardingSessionStatus
                    ? $s->status->value
                    : (string) $s->status,
            ])
            ->all();
    }
}
