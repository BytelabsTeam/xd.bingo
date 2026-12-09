<?php

namespace App\Services\Chat;

use App\Models\ChatSession;
use App\Models\User;
use Illuminate\Support\Facades\Cache;

class ChatSessionContextCache
{
    public function get(int $sessionId): ?ChatSession
    {
        $payload = $this->store()->get($this->key($sessionId));

        if (! is_array($payload) || ! isset($payload['session']) || ! is_array($payload['session'])) {
            return null;
        }

        $session = new ChatSession;
        $session->setRawAttributes($payload['session'], true);
        $session->exists = true;

        if (isset($payload['member_one']) && is_array($payload['member_one'])) {
            $memberOne = new User;
            $memberOne->setRawAttributes($payload['member_one'], true);
            $memberOne->exists = true;
            $session->setRelation('memberOne', $memberOne);
        }

        if (isset($payload['member_two']) && is_array($payload['member_two'])) {
            $memberTwo = new User;
            $memberTwo->setRawAttributes($payload['member_two'], true);
            $memberTwo->exists = true;
            $session->setRelation('memberTwo', $memberTwo);
        }

        return $session;
    }

    public function put(ChatSession $session): void
    {
        $session->loadMissing(['memberOne', 'memberTwo']);

        $this->store()->put(
            $this->key($session->id),
            [
                'session' => $session->getAttributes(),
                'member_one' => $session->memberOne?->getAttributes(),
                'member_two' => $session->memberTwo?->getAttributes(),
            ],
            $this->ttlSeconds(),
        );
    }

    public function forget(int $sessionId): void
    {
        $this->store()->forget($this->key($sessionId));
    }

    private function key(int $sessionId): string
    {
        return "chat:session:ctx:{$sessionId}";
    }

    private function ttlSeconds(): int
    {
        return (int) config('nahsenas.chat_send.session_context_ttl', 300);
    }

    private function store()
    {
        return Cache::store(config('nahsenas.read_model_store', 'redis'));
    }
}
