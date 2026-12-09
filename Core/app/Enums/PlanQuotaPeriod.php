<?php

namespace App\Enums;

enum PlanQuotaPeriod: string
{
    case DiscoveryPeriod = 'discovery_period';
    case Subscription = 'subscription';
    case None = 'none';
}
