<?php

namespace App\Enums;

enum BroadcastStatus: string
{
    case Pending = 'Pending';
    case Sending = 'Sending';
    case Sent = 'Sent';
    case Failed = 'Failed';
}
