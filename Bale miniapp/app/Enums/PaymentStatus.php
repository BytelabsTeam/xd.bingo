<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'Pending';
    case Paid = 'Paid';
    case Failed = 'Failed';
    case Expired = 'Expired';
    case Canceled = 'Canceled';

    /**
     * Resolve a (possibly unknown) raw status string to an enum case,
     * defaulting to {@see self::Pending} so an unexpected core value never
     * looks like a terminal/successful payment.
     */
    public static function fromRaw(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Pending;
    }

    /**
     * A payment is terminal once it can no longer change state, so polling
     * can stop.
     */
    public function isTerminal(): bool
    {
        return $this !== self::Pending;
    }

    public function isPaid(): bool
    {
        return $this === self::Paid;
    }
}
