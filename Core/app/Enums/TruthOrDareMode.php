<?php

namespace App\Enums;

enum TruthOrDareMode: string
{
    case WithModerator = 'with_moderator';
    case UsersAskEachOther = 'users_ask_each_other';
}
