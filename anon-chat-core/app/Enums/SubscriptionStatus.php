<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Active = 'active';
    case Scheduled = 'scheduled';
    case Expired = 'expired';
    case Canceled = 'canceled';

    public function isCurrent(): bool
    {
        return $this === self::Active;
    }
}
