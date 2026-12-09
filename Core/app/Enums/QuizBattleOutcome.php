<?php

namespace App\Enums;

enum QuizBattleOutcome: string
{
    case Win = 'win';
    case Lose = 'lose';
    case Draw = 'draw';
}
