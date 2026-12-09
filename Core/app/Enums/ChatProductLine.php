<?php

namespace App\Enums;

enum ChatProductLine: string
{
    case AnonymousLink = 'AnonymousLink';
    case RandomMatch = 'RandomMatch';
    case DirectRequest = 'DirectRequest';
    case DirectChat = 'DirectChat';
    case Game = 'Game';
    case Support = 'Support';
}
