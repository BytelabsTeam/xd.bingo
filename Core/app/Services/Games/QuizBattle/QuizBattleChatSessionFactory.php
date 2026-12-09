<?php

namespace App\Services\Games\QuizBattle;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Models\ChatSession;
use App\Models\User;
use App\Services\AiMatch\AiMatchService;
use App\Services\Chat\ChatInboxService;
use Illuminate\Support\Facades\DB;

class QuizBattleChatSessionFactory
{
    public function __construct(
        private readonly ChatInboxService $inbox,
        private readonly AiMatchService $aiMatch,
    ) {}

    /**
     * Resolve chat for a queue match: prefer DirectChat, else reactivate Game, else create Game.
     */
    public function resolveForMatch(User $a, User $b): ChatSession
    {
        [$memberOneId, $memberTwoId] = $this->canonicalPair($a->id, $b->id);
        $pairKey = $memberOneId.':'.$memberTwoId;

        $direct = ChatSession::query()
            ->directChat()
            ->where('direct_chat_pair_key', $pairKey)
            ->first();

        if ($direct !== null) {
            $metadata = is_array($direct->metadata) ? $direct->metadata : [];
            if (($metadata['unmatched_at'] ?? null) === null) {
                if ($direct->status !== ChatSessionStatus::Active) {
                    $direct->update([
                        'status' => ChatSessionStatus::Active,
                        'started_at' => $direct->started_at ?? now(),
                        'ended_at' => null,
                    ]);
                }
                $this->aiMatch->unlockActiveChatPartners($a, $b);

                return $direct->fresh(['memberOne', 'memberTwo']);
            }
        }

        $game = ChatSession::query()
            ->gameChat()
            ->where('direct_chat_pair_key', $pairKey)
            ->first();

        if ($game !== null) {
            $game->update([
                'status' => ChatSessionStatus::Active,
                'started_at' => $game->started_at ?? now(),
                'ended_at' => null,
            ]);
            $this->inbox->upsertForSession($game->fresh(['memberOne', 'memberTwo']));
            $this->aiMatch->unlockActiveChatPartners($a, $b);

            return $game->fresh(['memberOne', 'memberTwo']);
        }

        return DB::transaction(function () use ($memberOneId, $memberTwoId, $pairKey, $a, $b): ChatSession {
            $session = ChatSession::query()->create([
                'product_line' => ChatProductLine::Game,
                'status' => ChatSessionStatus::Active,
                'member_one_id' => $memberOneId,
                'member_two_id' => $memberTwoId,
                'direct_chat_pair_key' => $pairKey,
                'started_at' => now(),
                'metadata' => ['origin' => 'quiz_battle_queue'],
            ]);

            $fresh = $session->fresh(['memberOne', 'memberTwo']);
            $this->inbox->upsertForSession($fresh);
            $this->aiMatch->unlockActiveChatPartners($a, $b);

            return $fresh;
        });
    }

    /** @return array{0: int, 1: int} */
    private function canonicalPair(int $userAId, int $userBId): array
    {
        return $userAId < $userBId
            ? [$userAId, $userBId]
            : [$userBId, $userAId];
    }
}
