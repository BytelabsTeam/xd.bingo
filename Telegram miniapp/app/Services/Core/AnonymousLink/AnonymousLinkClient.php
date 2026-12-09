<?php

namespace App\Services\Core\AnonymousLink;

use App\Contracts\Core\AnonymousLinkClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class AnonymousLinkClient implements AnonymousLinkClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function anonymousLinkResolve(string $slug): array
    {
        return $this->http->request('GET', '/api/anonymous-link/resolve', query: ['slug' => $slug]);
    }

    public function anonymousLinkSend(array $payload, ?string $externalUserId = null): array
    {
        return $this->http->request('POST', '/api/anonymous-link/send', $payload, $externalUserId);
    }

    public function anonymousLinkMyLink(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/anonymous-link/my-link', $externalUserId);
    }

    public function anonymousLinkInbox(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/anonymous-link/inbox', $externalUserId);
    }

    public function anonymousLinkOutbox(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/anonymous-link/outbox', $externalUserId);
    }

    public function anonymousLinkThread(string $externalUserId, int $threadId): array
    {
        return $this->http->memberRequest('GET', "/api/anonymous-link/threads/{$threadId}", $externalUserId);
    }

    public function anonymousLinkViewMessage(string $externalUserId, int $messageId): array
    {
        return $this->http->memberRequest('POST', "/api/anonymous-link/messages/{$messageId}/view", $externalUserId);
    }

    public function anonymousLinkLike(string $externalUserId, int $messageId): array
    {
        return $this->http->memberRequest('POST', "/api/anonymous-link/messages/{$messageId}/like", $externalUserId);
    }

    public function anonymousLinkReply(string $externalUserId, int $threadId, array $payload): array
    {
        return $this->http->memberRequest('POST', "/api/anonymous-link/threads/{$threadId}/reply", $externalUserId, $payload);
    }

    public function anonymousLinkBlocks(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/anonymous-link/blocks', $externalUserId);
    }

    public function anonymousLinkBlock(string $externalUserId, string $senderKey): array
    {
        return $this->http->memberRequest('POST', '/api/anonymous-link/blocks', $externalUserId, [
            'sender_key' => $senderKey,
        ]);
    }

    public function anonymousLinkUnblock(string $externalUserId, string $senderKey): void
    {
        $this->http->memberRequest('DELETE', '/api/anonymous-link/blocks/'.rawurlencode($senderKey), $externalUserId);
    }
}
