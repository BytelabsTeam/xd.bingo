<?php

namespace App\Enums;

enum ReportSource: string
{
    case Discovery = 'Discovery';
    case Chat = 'Chat';
    case AnonymousLink = 'AnonymousLink';
}
