<?php

namespace App\Enums;

enum PlanDuration: string
{
    case OneMonth = '1_month';
    case SixMonths = '6_months';
    case OneYear = '1_year';

    public function days(): int
    {
        return match ($this) {
            self::OneMonth => 30,
            self::SixMonths => 180,
            self::OneYear => 365,
        };
    }

    /** Calendar-month divisor for equivalent MRR (not day-based). */
    public function months(): int
    {
        return match ($this) {
            self::OneMonth => 1,
            self::SixMonths => 6,
            self::OneYear => 12,
        };
    }
}
