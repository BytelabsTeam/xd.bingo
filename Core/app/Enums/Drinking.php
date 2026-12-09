<?php

namespace App\Enums;

enum Drinking: string
{
    case Frequently = 'Frequently';
    case Socially = 'Socially';
    case Rarely = 'Rarely';
    case Never = 'Never';
    case Sober = 'Sober';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::Frequently => 'زیاد',
            self::Socially => 'در جمع',
            self::Rarely => 'به‌ندرت',
            self::Never => 'هرگز',
            self::Sober => 'هشیار / ترک‌کرده',
        };
    }
}
