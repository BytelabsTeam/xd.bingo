<?php

namespace App\Enums;

enum ReferralStatus: string
{
    case Invited = 'Invited';
    case Qualified = 'Qualified';
    case Rewarded = 'Rewarded';
}
