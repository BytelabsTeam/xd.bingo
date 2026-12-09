<?php

namespace App\Support;

use DateTimeInterface;
use IntlDateFormatter;

final class JalaliDateFormatter
{
    public static function format(DateTimeInterface $date, string $pattern = 'yyyy/MM/dd'): string
    {
        $formatter = new IntlDateFormatter(
            'fa_IR@calendar=persian',
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            $date->getTimezone()->getName(),
            IntlDateFormatter::TRADITIONAL,
            $pattern,
        );

        $formatted = $formatter->format($date);

        return is_string($formatted) && $formatted !== ''
            ? $formatted
            : $date->format('Y-m-d');
    }
}
