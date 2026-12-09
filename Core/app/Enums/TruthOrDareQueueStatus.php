<?php

namespace App\Enums;

enum TruthOrDareQueueStatus: string
{
    case Searching = 'searching';
    case Matched = 'matched';
    case Cancelled = 'cancelled';
}
