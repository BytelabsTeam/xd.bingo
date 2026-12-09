<?php

namespace App\Enums;

enum MediaViewMode: string
{
    case Normal = 'Normal';
    case TimedCountdown = 'TimedCountdown';
    case ViewOnce = 'ViewOnce';
}
