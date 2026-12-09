<?php

namespace App\Services\Chat;

use Illuminate\Support\Facades\Cache;

class ChatClientMessageIdempotencyStore
{
    private const PENDING = 'pending';

    public function ttlSeconds(): int
    {
        return (int) config('nahsenas.chat_send.client_message_idempotency_ttl', 604800);
    }

    public function getMessageId(int $sessionId, string $clientMessageId): ?int
    {
        $value = $this->store()->get($this->key($sessionId, $clientMessageId));

        if ($value === null || $this->isPendingValue($value)) {
            return null;
        }

        return (int) $value;
    }

    public function isPending(int $sessionId, string $clientMessageId): bool
    {
        return $this->isPendingValue($this->store()->get($this->key($sessionId, $clientMessageId)));
    }

    public function getPendingSenderId(int $sessionId, string $clientMessageId): ?int
    {
        $value = $this->store()->get($this->key($sessionId, $clientMessageId));
        if (! is_string($value) || ! str_starts_with($value, self::PENDING.':')) {
            return null;
        }

        $senderId = (int) substr($value, strlen(self::PENDING) + 1);

        return $senderId > 0 ? $senderId : null;
    }

    public function markPending(int $sessionId, string $clientMessageId, ?int $senderId = null): bool
    {
        $value = $senderId !== null && $senderId > 0
            ? self::PENDING.':'.$senderId
            : self::PENDING;

        return $this->store()->add(
            $this->key($sessionId, $clientMessageId),
            $value,
            $this->ttlSeconds(),
        );
    }

    public function markPersisted(int $sessionId, string $clientMessageId, int $messageId): void
    {
        $this->store()->put(
            $this->key($sessionId, $clientMessageId),
            (string) $messageId,
            $this->ttlSeconds(),
        );
    }

    public function forget(int $sessionId, string $clientMessageId): void
    {
        $this->store()->forget($this->key($sessionId, $clientMessageId));
    }

    private function isPendingValue(mixed $value): bool
    {
        if ($value === self::PENDING) {
            return true;
        }

        return is_string($value) && str_starts_with($value, self::PENDING.':');
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }

    private function key(int $sessionId, string $clientMessageId): string
    {
        return "chat:client_msg:{$sessionId}:{$clientMessageId}";
    }
}
