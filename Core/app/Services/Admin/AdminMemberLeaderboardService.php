<?php

namespace App\Services\Admin;

use App\Enums\AccountStatus;
use App\Enums\ChatProductLine;
use App\Enums\MessageContentType;
use App\Enums\VerificationStatus;
use App\Models\ChatMessage;
use App\Models\MemberLike;
use App\Models\MemberMatchHistory;
use App\Models\User;
use App\Services\Analytics\UserActivityEventRecorder;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AdminMemberLeaderboardService
{
    public const CACHE_TTL_SECONDS = 300;

    public const CACHE_KEY_PREFIX = 'admin:member_leaderboard:v1';

    public const LIMIT = 50;

    public const ANALYTICS_TIMEZONE = UserActivityEventRecorder::TIMEZONE;

    /** @var list<string> */
    public const RANGES = ['today', 'last_7d', 'last_30d', 'all'];

    /** @var array<string, int> */
    public const WEIGHTS = [
        'messages_sent' => 10,
        'messages_received' => 6,
        'matches' => 5,
        'likes_given' => 1,
        'likes_received' => 2,
    ];

    public function leaderboard(string $range = 'last_7d'): array
    {
        if (! in_array($range, self::RANGES, true)) {
            $range = 'last_7d';
        }

        return Cache::remember(
            $this->cacheKey($range),
            self::CACHE_TTL_SECONDS,
            fn () => $this->build($range),
        );
    }

    public function refresh(string $range = 'last_7d'): array
    {
        if (! in_array($range, self::RANGES, true)) {
            $range = 'last_7d';
        }

        Cache::forget($this->cacheKey($range));

        $payload = $this->build($range);
        Cache::put($this->cacheKey($range), $payload, self::CACHE_TTL_SECONDS);

        return $payload;
    }

    public function warm(): void
    {
        foreach (self::RANGES as $range) {
            $this->refresh($range);
        }
    }

    public function invalidateCache(?string $range = null): void
    {
        if ($range !== null) {
            Cache::forget($this->cacheKey($range));

            return;
        }

        foreach (self::RANGES as $key) {
            Cache::forget($this->cacheKey($key));
        }
    }

    private function cacheKey(string $range): string
    {
        return self::CACHE_KEY_PREFIX.':'.$range;
    }

    /** @return array<string, mixed> */
    private function build(string $range): array
    {
        $generatedAt = now();
        $since = $this->rangeSince($range, $generatedAt);

        $activeIds = $this->activeMembersQuery()->pluck('id')->map(fn ($id) => (int) $id)->all();
        $activeSet = array_fill_keys($activeIds, true);

        $messagesSent = $this->countMessagesSent($since);
        $messagesReceived = $this->countMessagesReceived($since);
        $likesGiven = $this->countLikesGiven($since);
        $likesReceived = $this->countLikesReceived($since);
        $matches = $this->countMatches($since);

        $userIds = collect([
            ...array_keys($messagesSent),
            ...array_keys($messagesReceived),
            ...array_keys($likesGiven),
            ...array_keys($likesReceived),
            ...array_keys($matches),
        ])->unique()->filter(fn (int $id) => isset($activeSet[$id]))->values();

        $scored = [];
        foreach ($userIds as $userId) {
            $metrics = [
                'messages_sent' => (int) ($messagesSent[$userId] ?? 0),
                'messages_received' => (int) ($messagesReceived[$userId] ?? 0),
                'likes_given' => (int) ($likesGiven[$userId] ?? 0),
                'likes_received' => (int) ($likesReceived[$userId] ?? 0),
                'matches' => (int) ($matches[$userId] ?? 0),
            ];

            $breakdown = [];
            $score = 0;
            foreach (self::WEIGHTS as $key => $weight) {
                $contribution = $metrics[$key] * $weight;
                $breakdown[$key] = $contribution;
                $score += $contribution;
            }

            if ($score <= 0) {
                continue;
            }

            $scored[] = [
                'user_id' => $userId,
                'score' => $score,
                'metrics' => $metrics,
                'score_breakdown' => $breakdown,
                'primary_signal' => $this->primarySignal($breakdown),
            ];
        }

        usort($scored, static function (array $a, array $b): int {
            if ($a['score'] !== $b['score']) {
                return $b['score'] <=> $a['score'];
            }
            if ($a['metrics']['messages_sent'] !== $b['metrics']['messages_sent']) {
                return $b['metrics']['messages_sent'] <=> $a['metrics']['messages_sent'];
            }

            return $a['user_id'] <=> $b['user_id'];
        });

        $top = array_slice($scored, 0, self::LIMIT);
        $members = $this->hydrateMembers(array_column($top, 'user_id'));

        $entries = [];
        foreach ($top as $index => $row) {
            $member = $members[$row['user_id']] ?? null;
            if ($member === null) {
                continue;
            }

            $entries[] = [
                'rank' => $index + 1,
                'score' => $row['score'],
                'primary_signal' => $row['primary_signal'],
                'member' => $member,
                'metrics' => $row['metrics'],
                'score_breakdown' => $row['score_breakdown'],
            ];
        }

        return [
            'meta' => [
                'range' => $range,
                'timezone' => self::ANALYTICS_TIMEZONE,
                'generated_at' => $generatedAt->toIso8601String(),
                'cached_at' => $generatedAt->toIso8601String(),
                'expires_at' => $generatedAt->copy()->addSeconds(self::CACHE_TTL_SECONDS)->toIso8601String(),
                'ttl_seconds' => self::CACHE_TTL_SECONDS,
            ],
            'weights' => self::WEIGHTS,
            'entries' => $entries,
        ];
    }

    private function rangeSince(string $range, Carbon $now): ?Carbon
    {
        return match ($range) {
            'today' => $now->copy()->timezone(self::ANALYTICS_TIMEZONE)->startOfDay()->utc(),
            'last_7d' => $now->copy()->subDays(7),
            'last_30d' => $now->copy()->subDays(30),
            default => null,
        };
    }

    /**
     * @return Builder<User>
     */
    private function activeMembersQuery(): Builder
    {
        return User::query()
            ->where('is_admin', false)
            ->where('account_status', AccountStatus::Active)
            ->whereNull('deleted_at');
    }

    /**
     * @return array<int, int>
     */
    private function countMessagesSent(?Carbon $since): array
    {
        $query = ChatMessage::withTrashed()
            ->join('chat_sessions', 'chat_sessions.id', '=', 'chat_messages.session_id')
            ->whereNotNull('chat_messages.sender_id')
            ->where('chat_messages.content_type', '!=', MessageContentType::System->value)
            ->where('chat_sessions.product_line', '!=', ChatProductLine::Support->value);

        if ($since !== null) {
            $query->where('chat_messages.created_at', '>=', $since);
        }

        return $query
            ->groupBy('chat_messages.sender_id')
            ->select('chat_messages.sender_id', DB::raw('COUNT(*) as cnt'))
            ->pluck('cnt', 'sender_id')
            ->mapWithKeys(fn ($cnt, $id) => [(int) $id => (int) $cnt])
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function countMessagesReceived(?Carbon $since): array
    {
        $query = ChatMessage::withTrashed()
            ->join('member_chat_inbox', 'member_chat_inbox.session_id', '=', 'chat_messages.session_id')
            ->join('chat_sessions', 'chat_sessions.id', '=', 'chat_messages.session_id')
            ->where('chat_messages.content_type', '!=', MessageContentType::System->value)
            ->where('chat_sessions.product_line', '!=', ChatProductLine::Support->value)
            ->where(function ($q): void {
                $q->whereNull('chat_messages.sender_id')
                    ->orWhereColumn('chat_messages.sender_id', '!=', 'member_chat_inbox.user_id');
            });

        if ($since !== null) {
            $query->where('chat_messages.created_at', '>=', $since);
        }

        return $query
            ->groupBy('member_chat_inbox.user_id')
            ->select('member_chat_inbox.user_id', DB::raw('COUNT(*) as cnt'))
            ->pluck('cnt', 'user_id')
            ->mapWithKeys(fn ($cnt, $id) => [(int) $id => (int) $cnt])
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function countLikesGiven(?Carbon $since): array
    {
        $query = MemberLike::query();
        if ($since !== null) {
            $query->where('created_at', '>=', $since);
        }

        return $query
            ->groupBy('liker_id')
            ->select('liker_id', DB::raw('COUNT(*) as cnt'))
            ->pluck('cnt', 'liker_id')
            ->mapWithKeys(fn ($cnt, $id) => [(int) $id => (int) $cnt])
            ->all();
    }

    /**
     * @return array<int, int>
     */
    private function countLikesReceived(?Carbon $since): array
    {
        $query = MemberLike::query();
        if ($since !== null) {
            $query->where('created_at', '>=', $since);
        }

        return $query
            ->groupBy('liked_id')
            ->select('liked_id', DB::raw('COUNT(*) as cnt'))
            ->pluck('cnt', 'liked_id')
            ->mapWithKeys(fn ($cnt, $id) => [(int) $id => (int) $cnt])
            ->all();
    }

    /**
     * Random-match history + mutual like matches (each participant counted once per event).
     *
     * @return array<int, int>
     */
    private function countMatches(?Carbon $since): array
    {
        $counts = [];

        $historyA = MemberMatchHistory::query();
        if ($since !== null) {
            $historyA->where('matched_at', '>=', $since);
        }
        foreach ($historyA->groupBy('user_a_id')->select('user_a_id', DB::raw('COUNT(*) as cnt'))->pluck('cnt', 'user_a_id') as $id => $cnt) {
            $counts[(int) $id] = ($counts[(int) $id] ?? 0) + (int) $cnt;
        }

        $historyB = MemberMatchHistory::query();
        if ($since !== null) {
            $historyB->where('matched_at', '>=', $since);
        }
        foreach ($historyB->groupBy('user_b_id')->select('user_b_id', DB::raw('COUNT(*) as cnt'))->pluck('cnt', 'user_b_id') as $id => $cnt) {
            $counts[(int) $id] = ($counts[(int) $id] ?? 0) + (int) $cnt;
        }

        $likeMatches = MemberLike::query()->whereNotNull('matched_at');
        if ($since !== null) {
            $likeMatches->where('matched_at', '>=', $since);
        }
        foreach ($likeMatches->groupBy('liker_id')->select('liker_id', DB::raw('COUNT(*) as cnt'))->pluck('cnt', 'liker_id') as $id => $cnt) {
            $counts[(int) $id] = ($counts[(int) $id] ?? 0) + (int) $cnt;
        }

        return $counts;
    }

    /**
     * @param  array<string, int>  $breakdown
     */
    private function primarySignal(array $breakdown): string
    {
        $bestKey = 'messages_sent';
        $bestValue = -1;
        foreach ($breakdown as $key => $value) {
            if ($value > $bestValue) {
                $bestValue = $value;
                $bestKey = $key;
            }
        }

        return $bestKey;
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{id: int, display_name: ?string, avatar_url: ?string, is_verified: bool}>
     */
    private function hydrateMembers(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()
            ->whereIn('id', $userIds)
            ->get(['id', 'display_name', 'avatar_path', 'verification_status'])
            ->mapWithKeys(function (User $user) {
                return [
                    (int) $user->id => [
                        'id' => (int) $user->id,
                        'display_name' => $user->display_name,
                        'avatar_url' => $user->avatar_path ? '/storage/'.$user->avatar_path : null,
                        'is_verified' => $user->verification_status === VerificationStatus::Verified,
                    ],
                ];
            })
            ->all();
    }
}
