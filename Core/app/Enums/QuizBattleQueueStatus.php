<?php

namespace App\Enums;

enum QuizBattleQueueStatus: string
{
    case Searching = 'searching';
    case Matched = 'matched';
    case Cancelled = 'cancelled';
}
