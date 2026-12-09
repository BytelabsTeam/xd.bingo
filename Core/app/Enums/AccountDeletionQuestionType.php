<?php

namespace App\Enums;

enum AccountDeletionQuestionType: string
{
    case SingleChoice = 'SingleChoice';
    case MultiChoice = 'MultiChoice';
    case FreeText = 'FreeText';
    case Scale = 'Scale';

    public function requiresOptions(): bool
    {
        return match ($this) {
            self::SingleChoice, self::MultiChoice => true,
            self::FreeText, self::Scale => false,
        };
    }
}
