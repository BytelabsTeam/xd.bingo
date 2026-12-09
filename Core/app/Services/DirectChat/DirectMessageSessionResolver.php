<?php

namespace App\Services\DirectChat;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Enums\PlanFeatureKey;
use App\Enums\ProductFeature;
use App\Exceptions\BusinessRuleException;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\AiMatch\AiMatchService;
use App\Services\Chat\ChatInboxService;
use App\Services\Features\FeatureGateService;
use App\Services\Games\QuizBattle\QuizBattleSessionConverter;
use App\Services\Plan\PlanGateService;
use App\Support\ApiErrorCode;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

class DirectMessageSessionResolver
{
    public function __construct(
        private readonly ChatInboxService $inbox,
        private readonly PlanGateService $planGate,
        private readonly FeatureGateService $featureGate,
        private readonly AiMatchService $aiMatch,
        private readonly QuizBattleSessionConverter $quizBattleConverter,
        private readonly DirectChatGateService $gate,
    ) {}

    public function resolveOrCreateSession(
        User $a,
        User $b,
        ?User $payer = null,
        bool $chargeDirectMessage = true,
        bool $requireDirectChatFeature = true,
    ): ChatSession {
        [$memberOneId, $memberTwoId] = $this->canonicalPair($a->id, $b->id);
        $actor = $payer ?? $a;

        $converted = $this->quizBattleConverter->convertGameToDirectChat($a, $b);
        if ($converted !== null) {
            $converted = $this->ensureAcceptedGate($converted, $actor);
            $this->aiMatch->unlockActiveChatPartners($a, $b);

            return $converted;
        }

        $existing = ChatSession::query()
            ->directChat()
            ->where('member_one_id', $memberOneId)
            ->where('member_two_id', $memberTwoId)
            ->first();

        if ($existing !== null) {
            $metadata = is_array($existing->metadata) ? $existing->metadata : [];
            if (($metadata['unmatched_at'] ?? null) !== null) {
                throw new BusinessRuleException(
                    'This conversation was permanently unmatched.',
                    ApiErrorCode::ChatUnmatched,
                );
            }

            if ($this->gate->isRejected($existing)) {
                throw new BusinessRuleException(
                    'This direct chat was declined.',
                    ApiErrorCode::DirectChatDeclined,
                );
            }

            if ($existing->status !== ChatSessionStatus::Active) {
                if ($requireDirectChatFeature) {
                    $this->featureGate->assertFeature($actor, ProductFeature::DirectChat);
                }

                $existing->update([
                    'status' => ChatSessionStatus::Active,
                    'started_at' => $existing->started_at ?? now(),
                    'ended_at' => null,
                ]);
                $existing = $existing->fresh(['memberOne', 'memberTwo']);
            }

            if (! $chargeDirectMessage && $this->gate->isPending($existing)) {
                $existing = $this->gate->stampAccepted($existing, $actor);
            }

            $this->aiMatch->unlockActiveChatPartners($a, $b);

            return $existing;
        }

        if ($requireDirectChatFeature) {
            $this->featureGate->assertFeature($actor, ProductFeature::DirectChat);
        }

        return $this->createSessionWithUnlock($payer ?? $a, $b, $memberOneId, $memberTwoId, $chargeDirectMessage);
    }

    private function createSessionWithUnlock(
        User $payer,
        User $target,
        int $memberOneId,
        int $memberTwoId,
        bool $chargeDirectMessage = true,
    ): ChatSession {
        $session = $this->createSession($payer, $target, $memberOneId, $memberTwoId, $chargeDirectMessage);
        $this->aiMatch->unlockActiveChatPartners($payer, $target);

        return $session;
    }

    private function createSession(User $payer, User $target, int $memberOneId, int $memberTwoId, bool $chargeDirectMessage = true): ChatSession
    {
        try {
            return DB::transaction(function () use ($payer, $target, $memberOneId, $memberTwoId, $chargeDirectMessage): ChatSession {
                if ($chargeDirectMessage) {
                    $this->planGate->assertAndConsume($payer, PlanFeatureKey::DirectMessage);
                }

                $gate = $chargeDirectMessage
                    ? $this->gate->pendingGateMetadata($payer)
                    : $this->gate->acceptedGateMetadata($payer);

                $session = ChatSession::query()->create([
                    'product_line' => ChatProductLine::DirectChat,
                    'status' => ChatSessionStatus::Active,
                    'member_one_id' => $memberOneId,
                    'member_two_id' => $memberTwoId,
                    'direct_chat_pair_key' => $memberOneId.':'.$memberTwoId,
                    'started_at' => now(),
                    'metadata' => [
                        'direct_chat_gate' => $gate,
                    ],
                ]);

                $fresh = $session->fresh(['memberOne', 'memberTwo']);
                $this->inbox->upsertForSession($fresh);

                return $fresh;
            });
        } catch (QueryException $e) {
            $existing = ChatSession::query()
                ->directChat()
                ->where('member_one_id', $memberOneId)
                ->where('member_two_id', $memberTwoId)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            throw $e;
        }
    }

    private function ensureAcceptedGate(ChatSession $session, User $actor): ChatSession
    {
        if ($this->gate->isAccepted($session)) {
            return $session;
        }

        return $this->gate->stampAccepted($session, $actor);
    }

    /** @return array{0: int, 1: int} */
    private function canonicalPair(int $userAId, int $userBId): array
    {
        return $userAId < $userBId
            ? [$userAId, $userBId]
            : [$userBId, $userAId];
    }
}
