<?php

namespace App\Services\Core\Discovery;

use App\Contracts\Core\DiscoveryClientInterface;
use App\Contracts\Core\CoreHttpClientInterface;

class DiscoveryClient implements DiscoveryClientInterface
{
    public function __construct(
        private readonly CoreHttpClientInterface $http,
    ) {}

    public function discoveryMeta(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/discovery/meta', $externalUserId);
    }

    public function discoveryList(string $externalUserId, int $page = 1): array
    {
        return $this->http->memberRequest('GET', '/api/discovery/list', $externalUserId, query: ['page' => $page]);
    }

    public function discoveryReport(string $externalUserId, int $targetUserId, ?string $reason = null): array
    {
        return $this->http->memberRequest('POST', '/api/discovery/report', $externalUserId, [
            'reported_user_id' => $targetUserId,
            'reason' => $reason,
        ]);
    }

    public function sendChatRequest(string $externalUserId, int $targetUserId): array
    {
        return $this->http->memberRequest('POST', '/api/chat-requests', $externalUserId, [
            'target_user_id' => $targetUserId,
        ]);
    }

    public function chatRequestsIncoming(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/chat-requests/incoming', $externalUserId);
    }

    public function chatRequestsOutgoing(string $externalUserId): array
    {
        return $this->http->memberRequest('GET', '/api/chat-requests/outgoing', $externalUserId);
    }

    public function getChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->http->memberRequest('GET', "/api/chat-requests/{$requestId}", $externalUserId);
    }

    public function acceptChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->http->memberRequest('POST', "/api/chat-requests/{$requestId}/accept", $externalUserId);
    }

    public function rejectChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->http->memberRequest('POST', "/api/chat-requests/{$requestId}/reject", $externalUserId);
    }

    public function cancelChatRequest(string $externalUserId, int $requestId): array
    {
        return $this->http->memberRequest('POST', "/api/chat-requests/{$requestId}/cancel", $externalUserId);
    }
}
