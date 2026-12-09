<?php

namespace App\Enums;

enum QuizBattleGameAction: string
{
    case PickCategory = 'pick_category';
    case RerollCategories = 'reroll_categories';
    case Answer = 'answer';
    case RevealAnswer = 'reveal_answer';
    case RemoveTwo = 'remove_two';
    case Feedback = 'feedback';
}
