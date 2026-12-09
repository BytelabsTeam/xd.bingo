<?php

namespace App\Enums;

enum ChatGamePhase: string
{
    case PickPlayer = 'pick_player';
    case PickCategory = 'pick_category';
    case QuestionShown = 'question_shown';
    case AwaitingContinue = 'awaiting_continue';
    case PickRoles = 'pick_roles';
    case AskerTurn = 'asker_turn';
    case Discussion = 'discussion';
    case Answering = 'answering';
    case BetweenRounds = 'between_rounds';
    case Ended = 'ended';
}
