<?php

namespace App\Enums;

enum MediaViewMode: string
{
    case Normal = 'Normal';
    case TimedCountdown = 'TimedCountdown';
    case ViewOnce = 'ViewOnce';

    public function isRestricted(): bool
    {
        return $this !== self::Normal;
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
