<?php

namespace App\Enums;

enum VerificationStatus: string
{
    case Unverified = 'Unverified';
    case Verified = 'Verified';
}
