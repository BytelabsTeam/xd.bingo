<?php

namespace App\Enums;

enum ChatReactionEmoji: string
{
    case ThumbsUp = '👍';
    case Heart = '❤️';
    case Laugh = '😂';
    case Wow = '😮';
    case Sad = '😢';
    case Angry = '😡';
    case Fire = '🔥';
    case Clap = '👏';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
