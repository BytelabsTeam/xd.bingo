<?php

namespace App\Enums;

enum AiOnboardingSessionStatus: string
{
    case InProgress = 'InProgress';
    case Completed = 'Completed';
    case Abandoned = 'Abandoned';
}
