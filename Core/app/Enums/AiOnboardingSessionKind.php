<?php

namespace App\Enums;

enum AiOnboardingSessionKind: string
{
    case Initial = 'initial';
    case TagRestart = 'tag_restart';
    case AdminForced = 'admin_forced';
}
