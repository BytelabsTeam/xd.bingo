<?php

namespace App\Services\Support;

use App\Contracts\Support\SupportTicketStoreInterface;
use App\DTO\Support\SupportTicket;
use Illuminate\Contracts\Cache\Repository as CacheRepository;

class CacheSupportTicketStore implements SupportTicketStoreInterface
{
    /** How long a user is expected to type their message before we forget the prompt. */
    private const AWAITING_TTL = 1800; // 30 minutes

    /** How long an admin's "compose reply" mode stays active. */
    private const REPLYING_TTL = 1800; // 30 minutes

    /** How long an answered/open ticket stays resolvable. */
    private const TICKET_TTL = 604800; // 7 days

    public function __construct(
        private readonly CacheRepository $cache,
    ) {}

    public function markUserAwaiting(string $externalUserId): void
    {
        $this->cache->put($this->awaitingKey($externalUserId), true, self::AWAITING_TTL);
    }

    public function isUserAwaiting(string $externalUserId): bool
    {
        return (bool) $this->cache->get($this->awaitingKey($externalUserId), false);
    }

    public function clearUserAwaiting(string $externalUserId): void
    {
        $this->cache->forget($this->awaitingKey($externalUserId));
    }

    public function putTicket(SupportTicket $ticket): void
    {
        $this->cache->put($this->ticketKey($ticket->id), $ticket->toArray(), self::TICKET_TTL);
    }

    public function findTicket(string $ticketId): ?SupportTicket
    {
        $data = $this->cache->get($this->ticketKey($ticketId));

        return is_array($data) ? SupportTicket::fromArray($data) : null;
    }

    public function setAdminReplying(string $adminChatId, string $ticketId): void
    {
        $this->cache->put($this->replyingKey($adminChatId), $ticketId, self::REPLYING_TTL);
    }

    public function getAdminReplyingTicketId(string $adminChatId): ?string
    {
        $value = $this->cache->get($this->replyingKey($adminChatId));

        return $value !== null ? (string) $value : null;
    }

    public function clearAdminReplying(string $adminChatId): void
    {
        $this->cache->forget($this->replyingKey($adminChatId));
    }

    public function putUserSessionId(string $externalUserId, int $sessionId): void
    {
        $this->cache->put($this->userSessionKey($externalUserId), $sessionId, self::TICKET_TTL);
    }

    public function getUserSessionId(string $externalUserId): ?int
    {
        $value = $this->cache->get($this->userSessionKey($externalUserId));

        return $value !== null ? (int) $value : null;
    }

    private function userSessionKey(string $externalUserId): string
    {
        return "support:user_session:{$externalUserId}";
    }

    private function awaitingKey(string $externalUserId): string
    {
        return "support:awaiting:{$externalUserId}";
    }

    private function replyingKey(string $adminChatId): string
    {
        return "support:replying:{$adminChatId}";
    }

    private function ticketKey(string $ticketId): string
    {
        return "support:ticket:{$ticketId}";
    }
}
