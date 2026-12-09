<?php

namespace App\Enums;

enum ProductGame: string
{
    case TruthOrDare = 'truth_or_dare';
    case TruthOrDareAiAsk = 'truth_or_dare_ai_ask';
    case QuizBattle = 'quiz_battle';

    /** @return array<string, bool> */
    public static function defaults(): array
    {
        $defaults = [];

        foreach (self::cases() as $game) {
            $defaults[$game->value] = true;
        }

        return $defaults;
    }

    /** @return list<self> */
    public static function all(): array
    {
        return self::cases();
    }
}
