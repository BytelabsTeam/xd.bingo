<?php

namespace App\Enums;

enum ChatRequestStatus: string
{
    case Pending = 'Pending';
    case Waiting = 'Waiting';
    case Accepted = 'Accepted';
    case Rejected = 'Rejected';
    case Cancelled = 'Cancelled';
    case Expired = 'Expired';
}
