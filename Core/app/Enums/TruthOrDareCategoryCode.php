<?php

namespace App\Enums;

enum TruthOrDareCategoryCode: string
{
    case Truth = 'truth';
    case TruthAdult = 'truth_adult';
    case Dare = 'dare';
    case DareAdult = 'dare_adult';
}
