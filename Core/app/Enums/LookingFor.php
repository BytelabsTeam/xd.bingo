<?php

namespace App\Enums;

enum LookingFor: string
{
    case Marriage = 'Marriage';
    case LongTerm = 'LongTerm';
    case ShortTerm = 'ShortTerm';
    case Casual = 'Casual';
    case Friendship = 'Friendship';
    case Undecided = 'Undecided';

    /** @return list<string> */
    public static function values(): array
    {
        return array_map(static fn (self $case) => $case->value, self::cases());
    }

    public function label(string $locale = 'fa'): string
    {
        $labels = match ($this) {
            self::Marriage => ['fa' => 'ازدواج', 'en' => 'Marriage'],
            self::LongTerm => ['fa' => 'یه رابطه طولانی مدت', 'en' => 'Long-term relationship'],
            self::ShortTerm => ['fa' => 'یه رابطه کوتاه مدت', 'en' => 'Short-term relationship'],
            self::Casual => ['fa' => 'صمیمیت بدون تعهد', 'en' => 'Casual intimacy'],
            self::Friendship => ['fa' => 'دوستی', 'en' => 'Friendship'],
            self::Undecided => ['fa' => 'هنوز نمی‌دونم', 'en' => 'Not sure yet'],
        };

        $normalized = str_starts_with(strtolower($locale), 'en') ? 'en' : 'fa';

        return $labels[$normalized];
    }
}
