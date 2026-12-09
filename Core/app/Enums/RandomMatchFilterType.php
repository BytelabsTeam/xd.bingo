<?php

namespace App\Enums;

enum RandomMatchFilterType: string
{
    case MatchPreference = 'MatchPreference';
    case AgeRange = 'AgeRange';
    case Province = 'Province';
    case City = 'City';
    case TagPreference = 'TagPreference';
}
