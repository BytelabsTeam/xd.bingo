<?php

namespace App\Services\Realtime;

/**
 * Marks execution inside a Reverb MessageReceived client-event handler.
 * Broadcasts from this scope must not use ShouldBroadcastNow (HTTP back into Reverb).
 */
final class ReverbClientEventScope
{
    private static int $depth = 0;

    /**
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function run(callable $callback): mixed
    {
        self::$depth++;

        try {
            return $callback();
        } finally {
            self::$depth--;
        }
    }

    public static function active(): bool
    {
        return self::$depth > 0;
    }
}
