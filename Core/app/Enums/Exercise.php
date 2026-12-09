<?php

namespace App\Enums;

enum Exercise: string
{
    case EveryDay = 'EveryDay';
    case Frequently = 'Frequently';
    case Sometimes = 'Sometimes';
    case AlmostNever = 'AlmostNever';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    public function label(): string
    {
        return match ($this) {
            self::EveryDay => 'هر روز',
            self::Frequently => 'زیاد',
            self::Sometimes => 'گاهی',
            self::AlmostNever => 'تقریباً هیچ‌وقت',
        };
    }
}
