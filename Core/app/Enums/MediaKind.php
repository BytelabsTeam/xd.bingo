<?php

namespace App\Enums;

enum MediaKind: string
{
    case Image = 'Image';
    case Voice = 'Voice';
    case Video = 'Video';
    case Document = 'Document';
}
