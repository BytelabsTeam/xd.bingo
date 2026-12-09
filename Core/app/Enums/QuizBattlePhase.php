<?php

namespace App\Enums;

enum QuizBattlePhase: string
{
    case PickCategory = 'pick_category';
    case Answering = 'answering';
    case BetweenRounds = 'between_rounds';
    case Ended = 'ended';
}
