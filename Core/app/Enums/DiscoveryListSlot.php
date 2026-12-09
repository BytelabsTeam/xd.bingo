<?php

namespace App\Enums;

enum DiscoveryListSlot: string
{
    case Newcomer = 'Newcomer';
    case Organic = 'Organic';
    case VerifiedBoost = 'VerifiedBoost';
    case PaidBoost = 'PaidBoost';
    case ActiveNow = 'ActiveNow';
    case Saturated = 'Saturated';
    /** Blended ranking: highest overall affinity/quality score lane. */
    case Recommended = 'Recommended';
    /** Blended ranking: recent joiner or never-chatted face. */
    case FreshFace = 'FreshFace';
}
