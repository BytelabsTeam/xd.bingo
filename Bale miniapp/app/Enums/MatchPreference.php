<?php

namespace App\Enums;

enum MatchPreference: string
{
    case Anyone = 'Anyone';
    case MaleOnly = 'MaleOnly';
    case FemaleOnly = 'FemaleOnly';
}
