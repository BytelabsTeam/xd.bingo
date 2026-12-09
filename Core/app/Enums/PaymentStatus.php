<?php

namespace App\Enums;

enum PaymentStatus: string
{
    case Pending = 'Pending';
    case Paid = 'Paid';
    case Failed = 'Failed';
    case Expired = 'Expired';
    case Canceled = 'Canceled';

    public function isTerminal(): bool
    {
        return $this !== self::Pending;
    }
}
