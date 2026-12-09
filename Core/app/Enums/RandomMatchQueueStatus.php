<?php

namespace App\Enums;

enum RandomMatchQueueStatus: string
{
    case Searching = 'Searching';
    case Left = 'Left';
    case Matched = 'Matched';
}
