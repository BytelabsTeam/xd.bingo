<?php

namespace App\Contracts\Core;

interface AnonymousLinkClientInterface
{
    public function anonymousLinkResolve(string $slug): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function anonymousLinkSend(array $payload, ?string $externalUserId = null): array;

    public function anonymousLinkMyLink(string $externalUserId): array;

    public function anonymousLinkInbox(string $externalUserId): array;

    public function anonymousLinkOutbox(string $externalUserId): array;

    public function anonymousLinkThread(string $externalUserId, int $threadId): array;

    public function anonymousLinkViewMessage(string $externalUserId, int $messageId): array;

    public function anonymousLinkLike(string $externalUserId, int $messageId): array;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function anonymousLinkReply(string $externalUserId, int $threadId, array $payload): array;

    public function anonymousLinkBlocks(string $externalUserId): array;

    public function anonymousLinkBlock(string $externalUserId, string $senderKey): array;

    public function anonymousLinkUnblock(string $externalUserId, string $senderKey): void;
}
