<?php

namespace App\Services\Games\QuizBattle;

use App\Enums\ChatProductLine;
use App\Enums\ChatSessionStatus;
use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QuizBattleSessionConverter
{
    /**
     * If a Game chat exists for the pair, convert it to DirectChat (mid-game safe).
     * Returns the converted session or null when none exists.
     */
    public function convertGameToDirectChat(User $a, User $b): ?ChatSession
    {
        [$memberOneId, $memberTwoId] = $a->id < $b->id
            ? [$a->id, $b->id]
            : [$b->id, $a->id];
        $pairKey = $memberOneId.':'.$memberTwoId;

        return DB::transaction(function () use ($pairKey): ?ChatSession {
            $game = ChatSession::query()
                ->gameChat()
                ->where('direct_chat_pair_key', $pairKey)
                ->lockForUpdate()
                ->first();

            if ($game === null) {
                return null;
            }

            $existingDirect = ChatSession::query()
                ->directChat()
                ->where('direct_chat_pair_key', $pairKey)
                ->lockForUpdate()
                ->first();

            if ($existingDirect !== null) {
                // Prefer the real DirectChat; end the Game shell without CTA semantics.
                if ($game->id !== $existingDirect->id) {
                    $game->update([
                        'status' => ChatSessionStatus::Ended,
                        'ended_at' => now(),
                        'metadata' => array_merge(is_array($game->metadata) ? $game->metadata : [], [
                            'converted_to_direct_chat_id' => $existingDirect->id,
                        ]),
                    ]);
                }

                if ($existingDirect->status !== ChatSessionStatus::Active) {
                    $existingDirect->update([
                        'status' => ChatSessionStatus::Active,
                        'ended_at' => null,
                        'started_at' => $existingDirect->started_at ?? now(),
                    ]);
                }

                return $existingDirect->fresh(['memberOne', 'memberTwo']);
            }

            $meta = is_array($game->metadata) ? $game->metadata : [];
            $game->update([
                'product_line' => ChatProductLine::DirectChat,
                'status' => ChatSessionStatus::Active,
                'ended_at' => null,
                'started_at' => $game->started_at ?? now(),
                'metadata' => array_merge($meta, [
                    'converted_from_game' => true,
                    'converted_at' => now()->toIso8601String(),
                    'direct_chat_gate' => [
                        'status' => 'accepted',
                        'initiator_id' => $meta['direct_chat_gate']['initiator_id'] ?? null,
                        'accepted_at' => now()->toIso8601String(),
                        'rejected_at' => null,
                    ],
                ]),
            ]);

            return $game->fresh(['memberOne', 'memberTwo']);
        });
    }
}
