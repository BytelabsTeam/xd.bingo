<?php

namespace App\Support;

use Illuminate\Support\Str;

final class RealtimeClientEventName
{
    /**
     * Echo whisper('send-message') emits client-send-message; whisper('client-send-message')
     * incorrectly emits client-client-send-message (legacy Web SPA bug).
     */
    public static function normalize(string $eventName): string
    {
        if (Str::startsWith($eventName, 'client-client-')) {
            return 'client-'.Str::after($eventName, 'client-client-');
        }

        return $eventName;
    }
}
