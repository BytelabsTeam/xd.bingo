<?php

namespace App\Enums;

enum TruthOrDareGameAction: string
{
    case ChooseCategory = 'choose_category';
    case Reshuffle = 'reshuffle';
    case Answered = 'answered';
    case Continue = 'continue';
    case EndGame = 'end_game';
    case AiAsk = 'ai_ask';
}
