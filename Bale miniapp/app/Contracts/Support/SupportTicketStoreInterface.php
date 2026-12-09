<?php

namespace App\Contracts\Support;

use App\DTO\Support\SupportTicket;

/**
 * Persists the small amount of transient state the support flow needs. Backed by
 * the cache so the feature works without any database table or migration.
 */
interface SupportTicketStoreInterface
{
    public function markUserAwaiting(string $externalUserId): void;

    public function isUserAwaiting(string $externalUserId): bool;

    public function clearUserAwaiting(string $externalUserId): void;

    public function putTicket(SupportTicket $ticket): void;

    public function findTicket(string $ticketId): ?SupportTicket;

    public function setAdminReplying(string $adminChatId, string $ticketId): void;

    public function getAdminReplyingTicketId(string $adminChatId): ?string;

    public function clearAdminReplying(string $adminChatId): void;

    public function putUserSessionId(string $externalUserId, int $sessionId): void;

    public function getUserSessionId(string $externalUserId): ?int;
}
