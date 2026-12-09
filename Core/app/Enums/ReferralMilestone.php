<?php

namespace App\Enums;

enum ReferralMilestone: string
{
    case Pro = 'pro';
    case Plus = 'plus';
    case Ultra = 'ultra';

    public function threshold(): int
    {
        return match ($this) {
            self::Pro => 5,
            self::Plus => 10,
            self::Ultra => 20,
        };
    }

    public function planCode(): string
    {
        return $this->value;
    }

    public function duration(): PlanDuration
    {
        return PlanDuration::OneMonth;
    }

    public function ctaKey(): string
    {
        return match ($this) {
            self::Pro => 'referral.milestone.cta.next_plus',
            self::Plus => 'referral.milestone.cta.next_ultra',
            self::Ultra => 'referral.milestone.cta.complete',
        };
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Pro => self::Plus,
            self::Plus => self::Ultra,
            self::Ultra => null,
        };
    }

    /**
     * Lowest → highest.
     *
     * @return list<self>
     */
    public static function ladder(): array
    {
        return [self::Pro, self::Plus, self::Ultra];
    }
}
