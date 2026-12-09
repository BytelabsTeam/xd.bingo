<?php

namespace App\Contracts\ChatReply;

use App\DTO\ChatReply\PendingChatReply;

interface ChatReplyPendingStoreInterface
{
    public function put(string $externalUserId, PendingChatReply $pending): void;

    public function get(string $externalUserId): ?PendingChatReply;

    public function clear(string $externalUserId): void;
}
