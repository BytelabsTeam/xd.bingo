<?php

namespace App\Services\Support;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\ProductFeature;
use App\Exceptions\BusinessRuleException;
use App\Http\Resources\ChatSessionResource;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatInboxService;
use App\Services\Features\FeatureGateService;
use App\Support\ApiErrorCode;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\DB;

class SupportSessionService
{
    public function __construct(
        private readonly FeatureGateService $featureGate,
        private readonly ChatInboxService $inbox,
        private readonly SupportAgentRegistry $agents,
    ) {}

    public function resolveOrCreateSession(User $member): ChatSessionResource
    {
        $this->featureGate->assertFeature($member, ProductFeature::Support);

        $session = $this->findSessionForMember($member);

        if ($session === null) {
            $session = $this->createSession($member);
        }

        return new ChatSessionResource($session->load(['memberOne', 'memberTwo']), $member);
    }

    public function requireSessionForMember(User $member): ChatSession
    {
        $this->featureGate->assertFeature($member, ProductFeature::Support);

        $session = $this->findSessionForMember($member);

        if ($session === null) {
            $session = $this->createSession($member);
        }

        return $session;
    }

    /** @return AnonymousResourceCollection<int, \App\Http\Resources\SupportInboxItemResource> */
    public function listSessionsForAgent(User $agent, int $perPage = 30): AnonymousResourceCollection
    {
        $this->assertSupportAgent($agent);

        $paginator = \App\Models\MemberChatInbox::query()
            ->where('user_id', $agent->id)
            ->whereHas('session', fn ($q) => $q->where('product_line', ChatProductLine::Support))
            ->whereNotNull('last_message_at')
            ->with(['session.memberOne', 'lastMessage'])
            ->orderByDesc('last_message_at')
            ->paginate($perPage);

        return \App\Http\Resources\SupportInboxItemResource::collection($paginator);
    }

    public function findSessionForMember(User $member): ?ChatSession
    {
        return ChatSession::query()
            ->support()
            ->where('member_one_id', $member->id)
            ->first();
    }

    private function createSession(User $member): ChatSession
    {
        return DB::transaction(function () use ($member): ChatSession {
            $existing = ChatSession::query()
                ->support()
                ->where('member_one_id', $member->id)
                ->lockForUpdate()
                ->first();

            if ($existing) {
                return $existing;
            }

            $session = ChatSession::query()->create([
                'product_line' => ChatProductLine::Support,
                'status' => ChatSessionStatus::Active,
                'member_one_id' => $member->id,
                'member_two_id' => null,
                'started_at' => now(),
                'last_message_at' => null,
            ]);

            $this->inbox->upsertForSession($session->load(['memberOne', 'memberTwo']));

            return $session;
        });
    }

    private function assertSupportAgent(User $agent): void
    {
        if (! $this->agents->isSupportAgent($agent)) {
            throw new BusinessRuleException(
                'Support agent access is required.',
                ApiErrorCode::AuthSupportAgentRequired,
            );
        }
    }
}
