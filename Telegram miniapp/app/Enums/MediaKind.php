<?php

namespace App\Enums;

enum MediaKind: string
{
    case Image = 'Image';
    case Voice = 'Voice';
    case Video = 'Video';
    case Document = 'Document';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
