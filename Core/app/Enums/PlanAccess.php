<?php

namespace App\Enums;

enum PlanAccess: string
{
    case Denied = 'denied';
    case Binary = 'binary';
    case Quota = 'quota';
    case Unlimited = 'unlimited';

    public function isConsumable(): bool
    {
        return $this === self::Quota;
    }

    public function allowsUse(): bool
    {
        return $this !== self::Denied;
    }
}
