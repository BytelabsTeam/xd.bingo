<?php

namespace App\Services\Presence;

use App\Enums\LastSeenBucket;
use App\Enums\OnlineStatusVisibility;
use App\Models\User;
use App\Services\Settings\MemberPreferencesService;
use Carbon\CarbonInterface;

class MemberPresenceResolver
{
    public function __construct(
        private readonly UserPresenceRegistry $presence,
        private readonly MemberPreferencesService $preferences,
    ) {}

    /**
     * @return array{
     *     visibility: string,
     *     is_online: bool,
     *     last_seen_at: ?string,
     *     last_seen_bucket: ?string,
     *     online_expires_at: ?string
     * }
     */
    public function resolve(User $subject, ?User $viewer = null): array
    {
        $visibility = $this->preferences->onlineStatusVisibility($subject);
        $isOnline = $this->presence->isOnline($subject->id);
        $lastActiveAt = $subject->last_active_at;

        return $this->buildPresencePayload($visibility, $isOnline, $lastActiveAt, $subject->id);
    }

    /**
     * @param  \Illuminate\Support\Collection<int, User>|\Illuminate\Database\Eloquent\Collection<int, User>  $subjects
     * @return array<int, array{
     *     visibility: string,
     *     is_online: bool,
     *     last_seen_at: ?string,
     *     last_seen_bucket: ?string,
     *     online_expires_at: ?string
     * }>
     */
    public function resolveMany($subjects, User $viewer): array
    {
        if ($subjects->isEmpty()) {
            return [];
        }

        $onlineByUserId = $this->presence->areOnline($subjects->pluck('id')->all());
        $resolved = [];

        foreach ($subjects as $subject) {
            $visibility = $this->preferences->onlineStatusVisibility($subject);
            $isOnline = $onlineByUserId[$subject->id] ?? false;

            $resolved[$subject->id] = $this->buildPresencePayload(
                $visibility,
                $isOnline,
                $subject->last_active_at,
                $subject->id,
            );
        }

        return $resolved;
    }

    /**
     * @return array{
     *     visibility: string,
     *     is_online: bool,
     *     last_seen_at: ?string,
     *     last_seen_bucket: ?string,
     *     online_expires_at: ?string
     * }
     */
    private function buildPresencePayload(
        OnlineStatusVisibility $visibility,
        bool $isOnline,
        ?CarbonInterface $lastActiveAt,
        int $subjectUserId,
    ): array {
        if ($visibility === OnlineStatusVisibility::Nobody) {
            return [
                'visibility' => OnlineStatusVisibility::Nobody->value,
                'is_online' => false,
                'last_seen_at' => null,
                'last_seen_bucket' => $this->resolveFuzzyBucket($lastActiveAt, $isOnline)->value,
                'online_expires_at' => null,
            ];
        }

        return [
            'visibility' => OnlineStatusVisibility::Everybody->value,
            'is_online' => $isOnline,
            'last_seen_at' => $isOnline ? null : $lastActiveAt?->toIso8601String(),
            'last_seen_bucket' => null,
            'online_expires_at' => $isOnline ? $this->presence->onlineExpiresAt($subjectUserId) : null,
        ];
    }

    private function resolveFuzzyBucket(?CarbonInterface $lastActiveAt, bool $isOnline): LastSeenBucket
    {
        if ($isOnline || $lastActiveAt === null) {
            return LastSeenBucket::Recently;
        }

        $days = (int) $lastActiveAt->diffInDays(now());

        if ($days < 7) {
            return LastSeenBucket::Recently;
        }

        if ($days < 14) {
            return LastSeenBucket::WeekAgo;
        }

        return LastSeenBucket::LongAgo;
    }
}
