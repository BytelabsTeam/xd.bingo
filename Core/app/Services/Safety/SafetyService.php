<?php

namespace App\Services\Safety;

use App\Contracts\Safety\BlockCheckerInterface;
use App\DTO\Safety\BlockMemberData;
use App\Enums\BlockScope;
use App\Enums\ChatProductLine;
use App\Enums\ChatRequestStatus;
use App\Exceptions\BusinessRuleException;
use App\Support\ApiErrorCode;
use App\Http\Resources\BlockedMemberResource;
use App\Models\ChatSession;
use App\Models\MemberBlock;
use App\Models\User;
use App\Services\Chat\ChatBlockTeardownService;
use App\Services\Discovery\DiscoveryListCache;
use App\Services\Matching\RandomMatchService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SafetyService implements BlockCheckerInterface
{
    public function __construct(
        private readonly GlobalBlockCache $blockCache,
        private readonly BlockedUsersCache $blockedUsersCache,
    ) {}

    public function block(User $actor, BlockMemberData $data): void
    {
        if ((int) $actor->id === (int) $data->blockedUserId) {
            throw new BusinessRuleException(
                'You cannot block yourself.',
                ApiErrorCode::SafetyCannotBlockSelf,
            );
        }

        MemberBlock::query()->firstOrCreate([
            'blocker_id' => $actor->id,
            'blocked_user_id' => $data->blockedUserId,
            'scope' => $data->scope,
        ]);

        if ($data->scope !== BlockScope::Global) {
            return;
        }

        // Write-through true closes the stampede window where concurrent isBlocked
        // misses the DB and re-puts false after forget.
        $this->blockCache->put($actor->id, $data->blockedUserId, true);
        $this->blockedUsersCache->forget((int) $actor->id);
        $this->blockedUsersCache->forget((int) $data->blockedUserId);
        $this->invalidateDiscoveryForViewer((int) $actor->id);
        $this->invalidateLikesForViewer((int) $actor->id);
        $this->invalidateLikesForViewer((int) $data->blockedUserId);
        $this->invalidateProfileViewsForViewer((int) $actor->id);
        $this->invalidateProfileViewsForViewer((int) $data->blockedUserId);

        $blocked = User::query()->findOrFail($data->blockedUserId);

        app(RandomMatchService::class)->leaveQueue($actor);
        app(RandomMatchService::class)->leaveQueue($blocked);

        app(ChatBlockTeardownService::class)->endSharedSessions($actor, $blocked);
    }

    public function unblock(User $actor, User $blocked, BlockScope $scope = BlockScope::Global): void
    {
        MemberBlock::query()
            ->where('blocker_id', $actor->id)
            ->where('blocked_user_id', $blocked->id)
            ->where('scope', $scope)
            ->delete();

        if ($scope === BlockScope::Global) {
            $this->blockCache->put($actor->id, $blocked->id, false);
            $this->blockedUsersCache->forget((int) $actor->id);
            $this->blockedUsersCache->forget((int) $blocked->id);
            $this->invalidateDiscoveryForViewer((int) $actor->id);
            $this->invalidateLikesForViewer((int) $actor->id);
            $this->invalidateLikesForViewer((int) $blocked->id);
            $this->invalidateProfileViewsForViewer((int) $actor->id);
            $this->invalidateProfileViewsForViewer((int) $blocked->id);
        }
    }

    public function listBlocks(User $actor, BlockScope $scope = BlockScope::Global): AnonymousResourceCollection
    {
        $blocks = MemberBlock::query()
            ->where('blocker_id', $actor->id)
            ->where('scope', $scope)
            ->whereNotNull('blocked_user_id')
            ->with('blockedUser')
            ->orderByDesc('created_at')
            ->get();

        return BlockedMemberResource::collection($blocks);
    }

    public function assertNotBlocked(User $a, User $b): void
    {
        if ($this->isBlocked($a, $b)) {
            throw new BusinessRuleException(
                'This action is not allowed because of a block.',
                ApiErrorCode::SafetyBlocked,
            );
        }
    }

    public function blockedUserIdsFor(User $viewer): array
    {
        $cached = $this->blockedUsersCache->get((int) $viewer->id);
        if ($cached !== null) {
            return $cached;
        }

        $blockedByViewer = MemberBlock::query()
            ->where('blocker_id', $viewer->id)
            ->where('scope', BlockScope::Global)
            ->whereNotNull('blocked_user_id')
            ->pluck('blocked_user_id')
            ->all();

        $blockedViewer = MemberBlock::query()
            ->where('blocked_user_id', $viewer->id)
            ->where('scope', BlockScope::Global)
            ->pluck('blocker_id')
            ->all();

        $blocked = array_values(array_unique(array_merge($blockedByViewer, $blockedViewer)));
        $this->blockedUsersCache->put((int) $viewer->id, $blocked);

        return $blocked;
    }

    public function usersWithPendingDirectRequestTo(User $viewer): array
    {
        return ChatSession::query()
            ->directRequests()
            ->whereIn('request_status', [ChatRequestStatus::Pending, ChatRequestStatus::Waiting])
            ->where(function ($q) use ($viewer): void {
                $q->where('initiator_id', $viewer->id)
                    ->orWhere('recipient_id', $viewer->id);
            })
            ->get()
            ->flatMap(fn (ChatSession $s) => [$s->initiator_id, $s->recipient_id])
            ->filter(fn (?int $id) => $id && $id !== $viewer->id)
            ->unique()
            ->values()
            ->all();
    }

    public function isBlocked(User $a, User $b): bool
    {
        $cached = $this->blockCache->get($a->id, $b->id);
        if ($cached !== null) {
            return $cached;
        }

        $blocked = MemberBlock::query()
            ->where('scope', BlockScope::Global)
            ->where(function ($q) use ($a, $b): void {
                $q->where(fn ($q2) => $q2->where('blocker_id', $a->id)->where('blocked_user_id', $b->id))
                    ->orWhere(fn ($q2) => $q2->where('blocker_id', $b->id)->where('blocked_user_id', $a->id));
            })
            ->exists();

        $this->blockCache->put($a->id, $b->id, $blocked);

        return $blocked;
    }

    private function invalidateDiscoveryForViewer(int $viewerId): void
    {
        app(DiscoveryListCache::class)->invalidateForViewer($viewerId);
    }

    private function invalidateLikesForViewer(int $viewerId): void
    {
        app(\App\Services\Likes\LikesReceivedListCache::class)->forget($viewerId);
    }

    private function invalidateProfileViewsForViewer(int $viewerId): void
    {
        app(\App\Services\ProfileViews\ProfileViewsReceivedListCache::class)->forget($viewerId);
    }
}
