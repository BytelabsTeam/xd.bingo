<?php

namespace App\Enums;

enum ChatSessionStatus: string
{
    case Searching = 'Searching';
    case Active = 'Active';
    case Ended = 'Ended';
}
