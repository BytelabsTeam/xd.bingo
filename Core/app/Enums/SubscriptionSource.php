<?php

namespace App\Enums;

enum SubscriptionSource: string
{
    case Purchase = 'purchase';
    case Admin = 'admin';
    case Reward = 'reward';
    case Referral = 'referral';
}
