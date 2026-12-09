<?php

namespace App\Enums;

enum QuizBattleFeedbackVote: string
{
    case Cool = 'cool';
    case Disliked = 'disliked';
    case WrongAnswer = 'wrong_answer';
}
