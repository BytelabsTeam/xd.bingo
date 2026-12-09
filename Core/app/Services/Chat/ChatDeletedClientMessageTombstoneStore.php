<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

/**
 * Tombstones client_message_id values that were deleted before (or without) persist
 * so outbound accept/persist cannot resurrect the message.
 */
class ChatDeletedClientMessageTombstoneStore
{
    public function ttlSeconds(): int
    {
        return (int) config(
            'nahsenas.chat_send.deleted_client_message_tombstone_ttl',
            config('nahsenas.chat_send.client_message_idempotency_ttl', 604800),
        );
    }

    public function put(int $sessionId, string $clientMessageId): void
    {
        $this->store()->put(
            $this->key($sessionId, $clientMessageId),
            '1',
            $this->ttlSeconds(),
        );
    }

    public function has(int $sessionId, string $clientMessageId): bool
    {
        return $this->store()->has($this->key($sessionId, $clientMessageId));
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }

    private function key(int $sessionId, string $clientMessageId): string
    {
        return "chat:deleted_client_msg:{$sessionId}:{$clientMessageId}";
    }
}
