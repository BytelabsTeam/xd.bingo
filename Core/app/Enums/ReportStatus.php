<?php

namespace App\Enums;

enum ReportStatus: string
{
    case Open = 'Open';
    case Reviewed = 'Reviewed';
    case Dismissed = 'Dismissed';
}
