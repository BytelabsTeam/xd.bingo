<?php

namespace App\Services\Presence;

use App\Events\Realtime\UserPresenceUpdatedBroadcast;
use App\Events\Realtime\UserPresenceUpdatedQueuedBroadcast;
use App\Models\MemberChatInbox;
use App\Models\User;
use App\Services\Analytics\UserActivityEventRecorder;
use App\Services\Realtime\ReverbClientEventScope;
use Illuminate\Support\Facades\DB;

class UserPresenceService
{
    private const LAST_ACTIVE_TOUCH_MINUTES = 1;

    public function __construct(
        private readonly UserPresenceRegistry $presence,
        private readonly MemberPresenceResolver $resolver,
        private readonly UserActivityEventRecorder $activityEvents,
    ) {}

    /**
     * Throttled last-seen write for real client activity (heartbeat, MiniApp open).
     */
    public function touchLastActiveAt(User $user): void
    {
        $lastActiveAt = $user->last_active_at;

        if ($lastActiveAt !== null && $lastActiveAt->diffInMinutes(now()) < self::LAST_ACTIVE_TOUCH_MINUTES) {
            return;
        }

        DB::table('users')
            ->where('id', $user->id)
            ->update(['last_active_at' => now()]);

        $this->activityEvents->recordPresence($user);
    }

    public function heartbeat(User $user): void
    {
        $this->presence->touch($user->id);
        $this->touchLastActiveAt($user);
        $this->broadcastToPartners($user);
    }

    public function markConnected(User $user, ?string $socketId = null): void
    {
        if (is_string($socketId) && $socketId !== '') {
            $this->presence->bindSocket($user->id, $socketId);
        }

        $this->heartbeat($user);
    }

    public function handleSocketDisconnected(string $socketId): void
    {
        $userId = $this->presence->releaseSocket($socketId);
        if ($userId === null) {
            return;
        }

        if (! $this->presence->markOffline($userId)) {
            return;
        }

        $user = User::query()->find($userId);
        if ($user) {
            $this->broadcastToPartners($user);
        }
    }

    public function broadcastToPartners(User $user): void
    {
        $user->refresh();

        $partnerIds = MemberChatInbox::query()
            ->where('user_id', $user->id)
            ->whereNotNull('partner_user_id')
            ->distinct()
            ->pluck('partner_user_id');

        foreach ($partnerIds as $partnerId) {
            $partner = User::query()->find($partnerId);
            if (! $partner) {
                continue;
            }

            $presence = $this->resolver->resolve($user, $partner);

            $this->dispatchPresenceUpdate($partner->id, $user->id, $presence);
        }
    }

    /**
     * @param  array<string, mixed>  $presence
     */
    private function dispatchPresenceUpdate(int $viewerUserId, int $subjectUserId, array $presence): void
    {
        if (ReverbClientEventScope::active()) {
            UserPresenceUpdatedQueuedBroadcast::dispatch($viewerUserId, $subjectUserId, $presence);

            return;
        }

        UserPresenceUpdatedBroadcast::dispatch($viewerUserId, $subjectUserId, $presence);
    }
}
