<?php

namespace App\Support;

final class AccountDeletionConfirmation
{
    public const PHRASE = 'حذف';

    public const REASON_SELF_DELETE = 'self_delete';

    public static function matches(string $value): bool
    {
        return trim($value) === self::PHRASE;
    }
}
