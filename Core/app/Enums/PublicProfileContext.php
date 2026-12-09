<?php

namespace App\Enums;

enum PublicProfileContext: string
{
    case Discovery = 'Discovery';
    case RandomReveal = 'RandomReveal';
    case DirectChat = 'DirectChat';
    case OnboardingMatchPreview = 'OnboardingMatchPreview';
    case AiMatchList = 'AiMatchList';
    case AiMatchUnlocked = 'AiMatchUnlocked';
    case LikeReceived = 'LikeReceived';
    case LikeUnlocked = 'LikeUnlocked';
    case ProfileViewReceived = 'ProfileViewReceived';
    case ProfileViewUnlocked = 'ProfileViewUnlocked';
}
