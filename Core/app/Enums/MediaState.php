<?php

namespace App\Enums;

enum MediaState: string
{
    case Available = 'available';
    case Locked = 'locked';
    case Open = 'open';
    case Expired = 'expired';
}
