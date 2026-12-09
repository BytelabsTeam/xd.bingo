<?php

namespace App\Enums;

enum PlanDiscountType: string
{
    case None = 'none';
    case Percentage = 'percentage';
    case Fixed = 'fixed';
}
