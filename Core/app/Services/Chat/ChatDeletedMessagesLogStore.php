<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Per-participant Redis/cache log of deleted message ids for missed-sync on chat open.
 * Fetch path must not hit the database.
 */
class ChatDeletedMessagesLogStore
{
    public function ttlSeconds(): int
    {
        return (int) config('nahsenas.chat_send.deleted_messages_log_ttl', 604800);
    }

    /**
     * @param  list<int>  $participantUserIds
     */
    public function append(
        int $sessionId,
        array $participantUserIds,
        ?int $messageId,
        ?string $clientMessageId,
        ?int $deletedAtMs = null,
    ): int {
        $deletedAtMs ??= (int) floor(microtime(true) * 1000);
        $entry = [
            'message_id' => $messageId,
            'client_message_id' => $clientMessageId,
            'deleted_at_ms' => $deletedAtMs,
        ];

        foreach (array_unique($participantUserIds) as $userId) {
            $key = $this->key($sessionId, (int) $userId);
            /** @var list<array{message_id: int|null, client_message_id: string|null, deleted_at_ms: int}> $entries */
            $entries = $this->store()->get($key, []);
            if (! is_array($entries)) {
                $entries = [];
            }
            $entries[] = $entry;
            $this->store()->put($key, $entries, $this->ttlSeconds());
        }

        return $deletedAtMs;
    }

    /**
     * @return array{deletions: list<array{message_id: int|null, client_message_id: string|null, deleted_at_ms: int}>, next_since: int}
     */
    public function fetchSince(int $sessionId, int $userId, int $sinceMs): array
    {
        $key = $this->key($sessionId, $userId);
        /** @var list<array{message_id?: int|null, client_message_id?: string|null, deleted_at_ms?: int}> $entries */
        $entries = $this->store()->get($key, []);
        if (! is_array($entries)) {
            $entries = [];
        }

        $deletions = [];
        $nextSince = $sinceMs;

        foreach ($entries as $decoded) {
            if (! is_array($decoded)) {
                continue;
            }

            $deletedAtMs = (int) ($decoded['deleted_at_ms'] ?? 0);
            if ($deletedAtMs <= $sinceMs) {
                continue;
            }

            $messageId = $decoded['message_id'] ?? null;
            $clientMessageId = $decoded['client_message_id'] ?? null;

            $deletions[] = [
                'message_id' => $messageId !== null ? (int) $messageId : null,
                'client_message_id' => is_string($clientMessageId) ? $clientMessageId : null,
                'deleted_at_ms' => $deletedAtMs,
            ];

            if ($deletedAtMs > $nextSince) {
                $nextSince = $deletedAtMs;
            }
        }

        return [
            'deletions' => $deletions,
            'next_since' => $nextSince,
        ];
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }

    private function key(int $sessionId, int $userId): string
    {
        return "chat:deleted_log:{$sessionId}:{$userId}";
    }
}
