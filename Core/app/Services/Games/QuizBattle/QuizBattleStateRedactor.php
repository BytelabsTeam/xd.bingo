<?php

namespace App\Services\Games\QuizBattle;

class QuizBattleStateRedactor
{
    /**
     * Hide opponent round scores/answers until the viewer finished that round.
     *
     * @param  array<string, mixed>  $state
     * @return array<string, mixed>
     */
    public function forViewer(array $state, int $viewerId): array
    {
        $viewerKey = (string) $viewerId;
        $rounds = $state['rounds'] ?? [];
        if (! is_array($rounds)) {
            return $state;
        }

        $memberIds = array_map('strval', $state['member_ids'] ?? array_keys($state['scores'] ?? []));
        $opponentId = null;
        foreach ($memberIds as $userId) {
            if ($userId !== $viewerKey) {
                $opponentId = $userId;
                break;
            }
        }

        $gameEnded = ($state['outcome'] ?? null) !== null
            || isset(($state['outcomes'] ?? [])[$viewerKey]);

        $redactedRounds = [];
        $opponentVisibleTotal = 0;

        foreach ($rounds as $round) {
            if (! is_array($round)) {
                continue;
            }

            $players = [];
            foreach (($round['players'] ?? []) as $pid => $pdata) {
                $players[(string) $pid] = is_array($pdata) ? $pdata : [];
            }

            $viewerFinished = (bool) ($players[$viewerKey]['finished'] ?? false);
            $revealOpponent = $gameEnded || $viewerFinished;

            if ($opponentId !== null && isset($players[$opponentId])) {
                if (! $revealOpponent) {
                    $players[$opponentId] = [
                        'finished' => (bool) ($players[$opponentId]['finished'] ?? false),
                        'score' => null,
                        'answers' => null,
                        'current_question_index' => null,
                        'powerups' => null,
                        'hidden' => true,
                    ];
                } else {
                    $opponentVisibleTotal += (int) ($players[$opponentId]['score'] ?? 0);
                }
            }

            $round['players'] = $players;
            $round['opponent_score_hidden'] = ! $revealOpponent;
            $redactedRounds[] = $round;
        }

        $state['rounds'] = $redactedRounds;

        if ($opponentId !== null && ! $gameEnded) {
            $scores = [];
            foreach (($state['scores'] ?? []) as $uid => $score) {
                $scores[(string) $uid] = (int) $score;
            }
            $scores[$opponentId] = $opponentVisibleTotal;
            $state['scores'] = $scores;
            $state['opponent_score_partial'] = true;
        }

        return $state;
    }
}
