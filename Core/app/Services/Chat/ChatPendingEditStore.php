<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Pending body edits for outbound messages that have not been persisted yet.
 * Applied in ChatOutboundPersistService after insert (unless tombstoned).
 */
class ChatPendingEditStore
{
    public function ttlSeconds(): int
    {
        return (int) config(
            'nahsenas.chat_send.pending_edit_ttl',
            config('nahsenas.chat_send.client_message_idempotency_ttl', 604800),
        );
    }

    public function put(int $sessionId, string $clientMessageId, string $body, int $editedByUserId): void
    {
        $this->store()->put(
            $this->key($sessionId, $clientMessageId),
            [
                'body' => $body,
                'edited_by_user_id' => $editedByUserId,
                'queued_at_ms' => (int) floor(microtime(true) * 1000),
            ],
            $this->ttlSeconds(),
        );
    }

    /**
     * @return array{body: string, edited_by_user_id: int, queued_at_ms: int}|null
     */
    public function get(int $sessionId, string $clientMessageId): ?array
    {
        $value = $this->store()->get($this->key($sessionId, $clientMessageId));
        if (! is_array($value) || ! isset($value['body']) || ! is_string($value['body'])) {
            return null;
        }

        return [
            'body' => $value['body'],
            'edited_by_user_id' => (int) ($value['edited_by_user_id'] ?? 0),
            'queued_at_ms' => (int) ($value['queued_at_ms'] ?? 0),
        ];
    }

    public function forget(int $sessionId, string $clientMessageId): void
    {
        $this->store()->forget($this->key($sessionId, $clientMessageId));
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }

    private function key(int $sessionId, string $clientMessageId): string
    {
        return "chat:pending_edit:{$sessionId}:{$clientMessageId}";
    }
}
