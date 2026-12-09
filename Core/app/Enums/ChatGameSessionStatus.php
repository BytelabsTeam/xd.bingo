<?php

namespace App\Enums;

enum ChatGameSessionStatus: string
{
    case Active = 'active';
    case Ended = 'ended';
}
