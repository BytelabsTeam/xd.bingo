<?php

namespace App\Enums;

enum LastSeenBucket: string
{
    case Recently = 'Recently';
    case WeekAgo = 'WeekAgo';
    case LongAgo = 'LongAgo';
}
