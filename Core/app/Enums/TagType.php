<?php

namespace App\Enums;

enum TagType: string
{
    case Appearance = 'Appearance';
    case Personality = 'Personality';
    case Habits = 'Habits';
    case Lifestyle = 'Lifestyle';
    case Interests = 'Interests';
    case Values = 'Values';
    case Behavior = 'Behavior';

    /** @return list<self> */
    public static function collectableCases(): array
    {
        return array_values(array_filter(
            self::cases(),
            fn (self $type) => $type !== self::Behavior,
        ));
    }
}
