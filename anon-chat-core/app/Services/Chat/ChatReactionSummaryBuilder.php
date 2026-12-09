<?php

namespace App\Services\Chat;

use App\Enums\ChatReactionEmoji;
use App\Models\ChatMessageReaction;
use Illuminate\Support\Collection;

class ChatReactionSummaryBuilder
{
    /**
     * @return list<array{emoji: string, count: int, includes_me: bool}>
     */
    public function buildForMessage(int $messageId, ?int $viewerUserId = null): array
    {
        /** @var Collection<int, object{emoji: string, user_id: int}> $rows */
        $rows = ChatMessageReaction::query()
            ->where('message_id', $messageId)
            ->get(['emoji', 'user_id']);

        if ($rows->isEmpty()) {
            return [];
        }

        $grouped = [];

        foreach ($rows as $row) {
            $emoji = $row->emoji instanceof \BackedEnum ? $row->emoji->value : (string) $row->emoji;

            if (! isset($grouped[$emoji])) {
                $grouped[$emoji] = ['emoji' => $emoji, 'count' => 0, 'includes_me' => false];
            }

            $grouped[$emoji]['count']++;
            if ($viewerUserId !== null && (int) $row->user_id === $viewerUserId) {
                $grouped[$emoji]['includes_me'] = true;
            }
        }

        $list = array_values($grouped);

        usort($list, function (array $a, array $b): int {
            if ($a['count'] !== $b['count']) {
                return $b['count'] <=> $a['count'];
            }

            return strcmp($a['emoji'], $b['emoji']);
        });

        return array_slice($list, 0, 3);
    }

    /**
     * @return list<array{emoji: string, count: int, reacted: bool}>
     */
    public function buildForMessageDetail(int $messageId, ?int $viewerUserId = null): array
    {
        return array_map(
            fn (array $row): array => [
                'emoji' => $row['emoji'],
                'count' => $row['count'],
                'reacted' => $row['includes_me'],
            ],
            $this->buildForMessage($messageId, $viewerUserId),
        );
    }

    /**
     * Post-action reaction counts for hot WS broadcasts before async persist.
     *
     * @return list<array{emoji: string, count: int, reacted: bool}>
     */
    public function buildForMessageDetailAfterPendingAction(
        int $messageId,
        int $actorUserId,
        string $action,
        ?ChatReactionEmoji $emoji = null,
    ): array {
        return array_map(
            fn (array $row): array => [
                'emoji' => $row['emoji'],
                'count' => $row['count'],
                'reacted' => false,
            ],
            $this->buildGroupedAfterPendingAction($messageId, $actorUserId, $action, $emoji),
        );
    }

    /**
     * @return list<array{emoji: string, count: int, includes_me: bool}>
     */
    public function buildForMessageAfterPendingAction(
        int $messageId,
        int $actorUserId,
        string $action,
        ?ChatReactionEmoji $emoji = null,
    ): array {
        return array_map(
            fn (array $row): array => [
                'emoji' => $row['emoji'],
                'count' => $row['count'],
                'includes_me' => false,
            ],
            $this->buildGroupedAfterPendingAction($messageId, $actorUserId, $action, $emoji),
        );
    }

    /**
     * @return list<array{emoji: string, count: int}>
     */
    private function buildGroupedAfterPendingAction(
        int $messageId,
        int $actorUserId,
        string $action,
        ?ChatReactionEmoji $emoji = null,
    ): array {
        /** @var Collection<int, object{emoji: string, user_id: int}> $rows */
        $rows = ChatMessageReaction::query()
            ->where('message_id', $messageId)
            ->get(['emoji', 'user_id']);

        /** @var array<string, array{emoji: string, count: int}> $grouped */
        $grouped = [];
        $actorCurrentEmoji = null;

        foreach ($rows as $row) {
            $emojiValue = $row->emoji instanceof \BackedEnum ? $row->emoji->value : (string) $row->emoji;

            if ((int) $row->user_id === $actorUserId) {
                $actorCurrentEmoji = $emojiValue;
            }

            if (! isset($grouped[$emojiValue])) {
                $grouped[$emojiValue] = ['emoji' => $emojiValue, 'count' => 0];
            }

            $grouped[$emojiValue]['count']++;
        }

        if ($action === 'set' && $emoji !== null) {
            $targetEmoji = $emoji->value;

            if ($actorCurrentEmoji !== null && $actorCurrentEmoji !== $targetEmoji) {
                $grouped[$actorCurrentEmoji]['count']--;
                if ($grouped[$actorCurrentEmoji]['count'] <= 0) {
                    unset($grouped[$actorCurrentEmoji]);
                }
            }

            if ($actorCurrentEmoji !== $targetEmoji) {
                if (! isset($grouped[$targetEmoji])) {
                    $grouped[$targetEmoji] = ['emoji' => $targetEmoji, 'count' => 0];
                }

                $grouped[$targetEmoji]['count']++;
            }
        } elseif ($action === 'remove' && $actorCurrentEmoji !== null && isset($grouped[$actorCurrentEmoji])) {
            $grouped[$actorCurrentEmoji]['count']--;
            if ($grouped[$actorCurrentEmoji]['count'] <= 0) {
                unset($grouped[$actorCurrentEmoji]);
            }
        }

        $list = array_values($grouped);

        usort($list, function (array $a, array $b): int {
            if ($a['count'] !== $b['count']) {
                return $b['count'] <=> $a['count'];
            }

            return strcmp($a['emoji'], $b['emoji']);
        });

        return array_slice($list, 0, 3);
    }

    /**
     * @param  Collection<int, int>|array<int, int>  $messageIds
     * @return array<int, list<array{emoji: string, count: int, reacted: bool}>>
     */
    public function buildForMessages(Collection|array $messageIds, ?int $viewerUserId = null): array
    {
        $ids = $messageIds instanceof Collection
            ? $messageIds->all()
            : $messageIds;

        $ids = array_values(array_unique(array_map(intval(...), $ids)));

        if ($ids === []) {
            return [];
        }

        /** @var Collection<int, object{message_id: int, emoji: string, user_id: int}> $rows */
        $rows = ChatMessageReaction::query()
            ->whereIn('message_id', $ids)
            ->get(['message_id', 'emoji', 'user_id']);

        if ($rows->isEmpty()) {
            return array_fill_keys($ids, []);
        }

        /** @var array<int, array<string, array{emoji: string, count: int, includes_me: bool}>> $groupedByMessage */
        $groupedByMessage = [];

        foreach ($rows as $row) {
            $messageId = (int) $row->message_id;
            $emoji = $row->emoji instanceof \BackedEnum ? $row->emoji->value : (string) $row->emoji;

            if (! isset($groupedByMessage[$messageId][$emoji])) {
                $groupedByMessage[$messageId][$emoji] = [
                    'emoji' => $emoji,
                    'count' => 0,
                    'includes_me' => false,
                ];
            }

            $groupedByMessage[$messageId][$emoji]['count']++;
            if ($viewerUserId !== null && (int) $row->user_id === $viewerUserId) {
                $groupedByMessage[$messageId][$emoji]['includes_me'] = true;
            }
        }

        $result = [];

        foreach ($ids as $messageId) {
            $groups = $groupedByMessage[$messageId] ?? [];
            $list = array_map(
                fn (array $row): array => [
                    'emoji' => $row['emoji'],
                    'count' => $row['count'],
                    'reacted' => $row['includes_me'],
                ],
                array_values($groups),
            );

            usort($list, function (array $a, array $b): int {
                if ($a['count'] !== $b['count']) {
                    return $b['count'] <=> $a['count'];
                }

                return strcmp($a['emoji'], $b['emoji']);
            });

            $result[$messageId] = array_slice($list, 0, 3);
        }

        return $result;
    }
}
