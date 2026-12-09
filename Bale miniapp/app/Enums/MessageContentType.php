<?php

namespace App\Enums;

enum MessageContentType: string
{
    case Text = 'Text';
    case Media = 'Media';
    case System = 'System';
}
