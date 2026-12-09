<?php

namespace App\Enums;

enum AnonymousSenderType: string
{
    case Guest = 'Guest';
    case Member = 'Member';
}
