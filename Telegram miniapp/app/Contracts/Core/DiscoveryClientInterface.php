<?php

namespace App\Contracts\Core;

interface DiscoveryClientInterface
{
    public function discoveryMeta(string $externalUserId): array;

    public function discoveryList(string $externalUserId, int $page = 1): array;

    public function discoveryReport(string $externalUserId, int $targetUserId, ?string $reason = null): array;

    public function sendChatRequest(string $externalUserId, int $targetUserId): array;

    public function chatRequestsIncoming(string $externalUserId): array;

    public function chatRequestsOutgoing(string $externalUserId): array;

    public function getChatRequest(string $externalUserId, int $requestId): array;

    public function acceptChatRequest(string $externalUserId, int $requestId): array;

    public function rejectChatRequest(string $externalUserId, int $requestId): array;

    public function cancelChatRequest(string $externalUserId, int $requestId): array;
}
