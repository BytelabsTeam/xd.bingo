<?php

namespace App\Support;

final class RealtimeChannel
{
    public static function user(int $userId): string
    {
        return 'user.'.$userId;
    }

    public static function session(int $sessionId): string
    {
        return 'session.'.$sessionId;
    }
}
