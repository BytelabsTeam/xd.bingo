<?php

use App\Models\ChatSession;
use App\Models\User;
use App\Services\Chat\ChatSessionAccessGuard;
use App\Services\Chat\ChatSessionChannelAuthCache;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('user.{userId}', function (User $user, int $userId): bool {
    return (int) $user->id === $userId;
});

Broadcast::channel('session.{sessionId}', function (User $user, int $sessionId): bool {
    $cache = app(ChatSessionChannelAuthCache::class);
    $cached = $cache->get($sessionId, $user->id);

    if ($cached !== null) {
        return $cached;
    }

    $session = ChatSession::query()->find($sessionId);

    if (! $session) {
        $cache->put($sessionId, $user->id, false);

        return false;
    }

    $allowed = app(ChatSessionAccessGuard::class)->userCanAccessSession($user, $session);
    $cache->put($sessionId, $user->id, $allowed);

    return $allowed;
});
