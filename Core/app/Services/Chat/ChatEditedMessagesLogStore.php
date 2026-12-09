<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Per-participant Redis/cache log of edited message bodies for missed-sync on chat open.
 * Fetch path must not hit the database.
 */
class ChatEditedMessagesLogStore
{
    public function ttlSeconds(): int
    {
        return (int) config('nahsenas.chat_send.edited_messages_log_ttl', 604800);
    }

    /**
     * @param  list<int>  $participantUserIds
     */
    public function append(
        int $sessionId,
        array $participantUserIds,
        ?int $messageId,
        ?string $clientMessageId,
        string $body,
        ?int $editedAtMs = null,
    ): int {
        $editedAtMs ??= (int) floor(microtime(true) * 1000);
        $entry = [
            'message_id' => $messageId,
            'client_message_id' => $clientMessageId,
            'body' => $body,
            'edited_at_ms' => $editedAtMs,
        ];

        foreach (array_unique($participantUserIds) as $userId) {
            $key = $this->key($sessionId, (int) $userId);
            /** @var list<array{message_id: int|null, client_message_id: string|null, body: string, edited_at_ms: int}> $entries */
            $entries = $this->store()->get($key, []);
            if (! is_array($entries)) {
                $entries = [];
            }
            $entries[] = $entry;
            $this->store()->put($key, $entries, $this->ttlSeconds());
        }

        return $editedAtMs;
    }

    /**
     * @return array{edits: list<array{message_id: int|null, client_message_id: string|null, body: string, edited_at_ms: int}>, next_since: int}
     */
    public function fetchSince(int $sessionId, int $userId, int $sinceMs): array
    {
        $key = $this->key($sessionId, $userId);
        /** @var list<array{message_id?: int|null, client_message_id?: string|null, body?: string, edited_at_ms?: int}> $entries */
        $entries = $this->store()->get($key, []);
        if (! is_array($entries)) {
            $entries = [];
        }

        $edits = [];
        $nextSince = $sinceMs;

        foreach ($entries as $decoded) {
            if (! is_array($decoded)) {
                continue;
            }

            $editedAtMs = (int) ($decoded['edited_at_ms'] ?? 0);
            if ($editedAtMs <= $sinceMs) {
                continue;
            }

            $messageId = $decoded['message_id'] ?? null;
            $clientMessageId = $decoded['client_message_id'] ?? null;
            $body = $decoded['body'] ?? null;
            if (! is_string($body)) {
                continue;
            }

            $edits[] = [
                'message_id' => $messageId !== null ? (int) $messageId : null,
                'client_message_id' => is_string($clientMessageId) ? $clientMessageId : null,
                'body' => $body,
                'edited_at_ms' => $editedAtMs,
            ];

            if ($editedAtMs > $nextSince) {
                $nextSince = $editedAtMs;
            }
        }

        return [
            'edits' => $edits,
            'next_since' => $nextSince,
        ];
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }

    private function key(int $sessionId, int $userId): string
    {
        return "chat:edited_log:{$sessionId}:{$userId}";
    }
}
